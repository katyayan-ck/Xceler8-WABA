<?php

declare(strict_types=1);

namespace App\Services\Platform\Comms;

use App\Exceptions\Waba\WabaApiException;
use App\Models\Comms\CommOutbox;
use App\Models\Waba\WabaAccount;
use App\Models\Waba\WabaConversation;
use App\Models\Waba\WabaMessage;
use App\Models\Waba\WabaTemplate;
use App\Services\Platform\Chat\ChatService;
use App\Services\Platform\Comms\Drivers\WhatsApp\WhatsAppSpoofDriver;
use App\Services\Platform\Settings\SettingsService;
use App\Services\Waba\WabaInboxService;
use App\Services\Waba\WabaTemplateService;
use App\Support\Result;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * WhatsApp — the one entry point (DEC-292, owner 24-11; FRS §15). Feature code (Notify's WhatsApp channel, business
 * notifications, quotation / booking messages) sends WhatsApp only through this service / the `WhatsApp` facade; it
 * never calls the WABA services or a provider itself.
 *
 * `send()` resolves the number (ContactService), honours STOP / refused consent, writes the `xlr8_comm_outbox` audit row,
 * then sends through the WABA module on the chosen account (`account`, else Settings `whatsapp.default_account`, else
 * the first active account): an APPROVED WABA template at any time, free text only inside the 24-hour window. The message
 * lands in the customer's WABA conversation (the one WhatsApp inbox) and, with `ref_type` / `ref_id`, a `WHATSAPP_SENT`
 * event on that record's timeline. Delivery statuses reach the outbox row through the WABA webhook.
 *
 *   WhatsApp::send(['to' => '+919876543210', 'template' => 'quotation_ready', 'vars' => ['Amit', 'XQ-1201'],
 *       'ref_type' => 'QUOTATION', 'ref_id' => 1201]);                  // Result data: {outbox_id, status, message_id, conversation_code, provider_message_id}
 *   WhatsApp::send(['to' => $personCode, 'text' => 'Your car is ready']);   // fails SESSION_CLOSED outside the window
 *
 * Spoof (DEC-293): Settings `whatsapp.spoof` — `auto` (default) records the message in the Comms sandbox instead of
 * failing when there is no active account or the template is not approved yet; `on` spoofs every send; `off` never.
 * A spoofed send answers ok with `spoofed: true` and `reason`; nothing reaches the customer.
 *
 * Failure codes: INVALID_MSISDN, CONSENT_DENIED, NO_ACCOUNT, TEMPLATE_NOT_FOUND, TEMPLATE_NO_EXTRA_TEXT, INVALID_TYPE,
 * SESSION_CLOSED, EMPTY, INVALID (a WABA validation message), SEND_FAILED (the provider refused).
 */
final class WhatsAppService
{
    /** Inject the contact, outbox, chat and settings services and the WABA inbox / template services it sends through. */
    public function __construct(
        private readonly ContactService $contacts,
        private readonly OutboxService $outbox,
        private readonly ChatService $chat,
        private readonly SettingsService $settings,
        private readonly WabaInboxService $inbox,
        private readonly WabaTemplateService $templates,
    ) {}

    /**
     * Send one WhatsApp message.
     *
     * @param  array{to: int|string, template?: string, vars?: array<int|string, scalar|null>, text?: string, type?: string, account?: string, name?: string, ref_type?: string, ref_id?: int, idempotency_key?: string}  $options
     *                                                                                                                                                                                                                              `template` = WABA template code or name; `vars` = values by placeholder key (`body.1`), by variable (`1`, `name`) or in order
     */
    public function send(array $options, ?int $actorId = null): Result
    {
        $actorId ??= auth(backpack_guard_name())->id() ?? auth()->id();
        $resolved = $this->contacts->resolve($options['to'], 'WHATSAPP');
        if ($resolved['address'] === null) {
            return Result::fail('INVALID_MSISDN', 'The destination is not a valid WhatsApp number.');
        }
        if ($this->contacts->suppressed('WHATSAPP', $resolved['address']) || $this->contacts->hasOptedOut($resolved['person_code'], 'WHATSAPP')) {
            return Result::fail('CONSENT_DENIED', 'This contact opted out of WhatsApp.');
        }
        // DEC-293: spoof (sandbox) instead of a real send — `on` always, `auto` only when it cannot go out for real yet
        $spoof = strtolower((string) $this->settings->get('whatsapp.spoof', 'auto'));
        $account = $this->account($options['account'] ?? null);
        if (! $account) {
            return $spoof !== 'off'
                ? $this->spoof($options, $resolved, $actorId, 'No active WhatsApp account yet.')
                : Result::fail('NO_ACCOUNT', 'No active WhatsApp account: add one on WhatsApp → Accounts.');
        }
        if ($spoof === 'on') {
            return $this->spoof($options, $resolved, $actorId, 'Settings whatsapp.spoof = on.');
        }
        $phone = ltrim($resolved['address'], '+');
        $conversation = $this->inbox->conversation($account, $phone, $options['name'] ?? null);

        $template = null;
        $values = [];
        $text = trim((string) ($options['text'] ?? ''));
        if (! empty($options['template'])) {
            if ($text !== '') {
                return Result::fail('TEMPLATE_NO_EXTRA_TEXT', 'A template message cannot carry extra text; use its variables.');
            }
            $template = $this->template($account, (string) $options['template']);
            if (! $template) {
                return $spoof === 'auto'
                    ? $this->spoof($options, $resolved, $actorId, 'Template "'.$options['template'].'" is not approved on account '.$account->name.' yet.')
                    : Result::fail('TEMPLATE_NOT_FOUND', 'No approved WhatsApp template "'.$options['template'].'" on account '.$account->name.'.');
            }
            if ($template->category === 'MARKETING' && ! $this->contacts->consented($resolved['person_code'], 'WHATSAPP')) {
                return Result::fail('CONSENT_DENIED', 'No WhatsApp consent for promotional messages (send marketing through a campaign).');
            }
            $values = $this->values($template, (array) ($options['vars'] ?? []));
        } else {
            if (strtoupper((string) ($options['type'] ?? 'TEXT')) !== 'TEXT') {
                return Result::fail('INVALID_TYPE', 'Only text or a template can be sent here; send files from the WhatsApp inbox.');
            }
            if (! $conversation->windowOpen()) {
                return Result::fail('SESSION_CLOSED', 'The 24-hour window is closed; send an approved template instead.');
            }
            if ($text === '') {
                return Result::fail('EMPTY', 'Nothing to send.');
            }
        }

        $queued = $this->outbox->queue([
            'channel' => 'WHATSAPP', 'to_address' => '+'.$phone, 'to_person_code' => $resolved['person_code'],
            'driver' => 'waba.'.strtolower($account->provider), 'envelope' => ['kind' => $template ? 'TEMPLATE' : 'SESSION', 'type' => 'TEXT'],
            'body_preview' => mb_substr($template ? $template->body_text : $text, 0, 500),
            'payload' => ['to' => $phone, 'account' => $account->code, 'template' => $template?->code, 'values' => $values ?: null, 'text' => $template ? null : $text],
            'template_code' => $template?->code, 'category' => $template?->category === 'MARKETING' ? 'PROMOTIONAL' : 'OPERATIONAL',
            'ref_type' => isset($options['ref_type']) ? strtoupper((string) $options['ref_type']) : null, 'ref_id' => $options['ref_id'] ?? null,
            'idempotency_key' => $options['idempotency_key'] ?? null, 'actor_id' => $actorId,
        ], dispatch: false);
        if (! $queued->ok || $queued->get('duplicate') || $queued->get('switched_off')) {
            return $queued;
        }
        $outboxId = (int) $queued->get('outbox_id');

        try {
            $message = $template
                ? $this->inbox->sendTemplate($conversation, $template->code, $values, $actorId)
                : $this->inbox->sendText($conversation, $text, $actorId);
        } catch (ValidationException $e) {
            $error = (string) collect($e->errors())->flatten()->first();
            $this->outbox->markFailed($outboxId, $error);

            return Result::fail($template ? 'INVALID' : 'SESSION_CLOSED', $error, ['outbox_id' => $outboxId]);
        } catch (WabaApiException $e) {
            $this->outbox->markFailed($outboxId, $e->getMessage());

            return Result::fail('SEND_FAILED', $e->getMessage(), ['outbox_id' => $outboxId]);
        }
        $this->outbox->markSent($outboxId, (string) $message->wa_message_id);

        if (isset($options['ref_type'], $options['ref_id']) && ($model = $this->chat->resolve(strtoupper((string) $options['ref_type']), (int) $options['ref_id']))) {
            $this->chat->event($model, 'WHATSAPP_SENT', 'WhatsApp '.($template ? 'template '.$template->name : 'message').' to '.$this->contacts->mask('+'.$phone),
                ['outbox_id' => $outboxId, 'conversation' => $conversation->code], $actorId);
        }

        return Result::ok(['outbox_id' => $outboxId, 'status' => 'SENT', 'message_id' => $message->id,
            'conversation_code' => $conversation->code, 'provider_message_id' => $message->wa_message_id]);
    }

    /**
     * The messages with a number (all accounts, or one), oldest first (WA-06).
     *
     * @return LengthAwarePaginator<int, WabaMessage>
     */
    public function thread(string $phone, ?string $accountCode = null, ?string $since = null, int $perPage = 50): LengthAwarePaginator
    {
        return WabaMessage::query()->whereIn('conversation_code', $this->conversationCodes($phone, $accountCode))
            ->when($since, fn ($q) => $q->where('created_at', '>=', Carbon::parse($since)))
            ->orderBy('created_at')->orderBy('id')->paginate($perPage);
    }

    /**
     * History of a number, filtered by account / direction / type / dates (FRS §15.2).
     *
     * @param  array{phone: string, account?: string, direction?: string, type?: string, from?: string, to?: string, with_media?: bool}  $filters
     * @return list<array{id: int, conversation_code: string, direction: string, type: string, body: ?string, media_id: ?string, status: string, sent_by: ?string, campaign_code: ?string, at: ?string}>
     */
    public function history(array $filters): array
    {
        return WabaMessage::query()->whereIn('conversation_code', $this->conversationCodes((string) $filters['phone'], $filters['account'] ?? null))
            ->when(in_array(strtoupper($filters['direction'] ?? 'ANY'), ['IN', 'OUT'], true), fn ($q) => $q->where('direction', strtoupper((string) $filters['direction'])))
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('type', strtolower((string) $t)))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', Carbon::parse($d)))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', Carbon::parse($d)->endOfDay()))
            ->when($filters['with_media'] ?? false, fn ($q) => $q->whereNotNull('media_id'))
            ->orderBy('created_at')->limit(2000)->get()
            ->map(fn (WabaMessage $m) => ['id' => $m->id, 'conversation_code' => $m->conversation_code, 'direction' => $m->direction, 'type' => $m->type,
                'body' => $m->body, 'media_id' => $m->media_id, 'status' => $m->status, 'sent_by' => $m->sent_by, 'campaign_code' => $m->campaign_code,
                'at' => $m->created_at?->toIso8601String()])->values()->all();
    }

    /**
     * DEC-293: record the message in the Comms sandbox through `WhatsAppSpoofDriver` instead of sending it — outbox row
     * (driver `spoof`, DELIVERED), the record's timeline event; never the provider, the customer or the WABA conversation.
     *
     * @param  array<string, mixed>  $options
     * @param  array{address: ?string, person_code: ?string}  $resolved
     */
    private function spoof(array $options, array $resolved, ?int $actorId, string $reason): Result
    {
        $text = trim((string) ($options['text'] ?? ''));
        $vars = array_map('strval', array_values((array) ($options['vars'] ?? [])));
        $rendered = $text !== '' ? $text : '['.($options['template'] ?? 'template').'] '.implode(' · ', $vars);
        $queued = $this->outbox->queue([
            'channel' => 'WHATSAPP', 'to_address' => $resolved['address'], 'to_person_code' => $resolved['person_code'],
            'driver' => WhatsAppSpoofDriver::NAME, 'envelope' => ['kind' => $text !== '' ? 'SESSION' : 'TEMPLATE', 'type' => 'TEXT', 'spoofed' => true],
            'body_preview' => mb_substr($rendered, 0, 500),
            'payload' => ['to' => ltrim((string) $resolved['address'], '+'), 'template' => $options['template'] ?? null, 'vars' => $options['vars'] ?? null,
                'text' => $text !== '' ? $text : null, 'rendered' => $rendered, 'spoof_reason' => $reason],
            'template_code' => $options['template'] ?? null, 'category' => 'OPERATIONAL',
            'ref_type' => isset($options['ref_type']) ? strtoupper((string) $options['ref_type']) : null, 'ref_id' => $options['ref_id'] ?? null,
            'idempotency_key' => $options['idempotency_key'] ?? null, 'actor_id' => $actorId,
        ], dispatch: false);
        if (! $queued->ok || $queued->get('duplicate') || $queued->get('switched_off')) {
            return $queued;
        }
        $outboxId = (int) $queued->get('outbox_id');
        $delivered = $this->outbox->deliver(CommOutbox::query()->findOrFail($outboxId));
        if (isset($options['ref_type'], $options['ref_id']) && ($model = $this->chat->resolve(strtoupper((string) $options['ref_type']), (int) $options['ref_id']))) {
            $this->chat->event($model, 'WHATSAPP_SENT', 'WhatsApp (spoofed, not sent) to '.$this->contacts->mask((string) $resolved['address']),
                ['outbox_id' => $outboxId, 'spoofed' => true], $actorId);
        }

        return Result::ok(['outbox_id' => $outboxId, 'status' => (string) ($delivered->get('status') ?? 'DELIVERED'), 'spoofed' => true,
            'reason' => $reason, 'provider_message_id' => $delivered->get('provider_message_id')]);
    }

    /** The account a send uses: the given active code, else Settings `whatsapp.default_account`, else the first active account (Meta first). */
    public function account(?string $code = null): ?WabaAccount
    {
        $active = WabaAccount::query()->where('is_active', true);
        foreach ([$code, (string) $this->settings->get('whatsapp.default_account', '')] as $wanted) {
            if ($wanted !== null && $wanted !== '' && ($account = (clone $active)->where('code', $wanted)->first())) {
                return $account;
            }
        }

        return $active->orderByRaw("provider = 'META' desc")->orderBy('id')->first();
    }

    /** An APPROVED template of the account by code or name. */
    private function template(WabaAccount $account, string $codeOrName): ?WabaTemplate
    {
        return WabaTemplate::query()->where('account_code', $account->code)->where('status', 'APPROVED')
            ->where(fn ($q) => $q->where('code', $codeOrName)->orWhere('name', $codeOrName))->orderBy('id')->first();
    }

    /**
     * The template's values by placeholder key (`body.1`): from `vars` by full key, by variable name / number, else in order.
     *
     * @param  array<int|string, scalar|null>  $vars
     * @return array<string, string>
     */
    private function values(WabaTemplate $template, array $vars): array
    {
        // a plain list fills the placeholders in order ({{1}} = the first value); keyed values match by key or variable
        $inOrder = array_values($vars);
        $keyed = ! array_is_list($vars);
        $values = [];
        foreach ($this->templates->placeholders($template) as $i => $p) {
            $variable = explode('.', $p['key'], 2)[1] ?? '';
            $values[$p['key']] = (string) ($keyed ? ($vars[$p['key']] ?? $vars[$variable] ?? $inOrder[$i] ?? '') : ($inOrder[$i] ?? ''));
        }

        return $values;
    }

    /** @return list<string> conversation codes of a number (all accounts, or one) */
    private function conversationCodes(string $phone, ?string $accountCode): array
    {
        $number = ltrim((string) $this->contacts->normalise($phone, 'WHATSAPP'), '+');

        return WabaConversation::query()->where('phone', $number)->when($accountCode, fn ($q, $a) => $q->where('account_code', $a))->pluck('code')->all();
    }
}
