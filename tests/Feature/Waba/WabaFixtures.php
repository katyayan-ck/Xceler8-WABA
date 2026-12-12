<?php

declare(strict_types=1);

namespace Tests\Feature\Waba;

use App\Models\User;
use App\Models\Waba\WabaAccount;
use App\Models\Waba\WabaCampaign;
use App\Models\Waba\WabaConversation;
use App\Models\Waba\WabaTemplate;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/**
 * WABA feature tests: an account, an approved template, a fake Meta (no live WhatsApp call ever leaves the test) and
 * webhook payloads shaped as Meta sends them. Each test runs in a rolled-back transaction. DEC-291: rows carry codes
 * (ZQ-prefixed test codes; the screens and services address them by code).
 */
trait WabaFixtures
{
    protected int $wamid = 0;

    protected ?\Closure $messagesHandler = null;

    protected bool $metaFaked = false;

    /** Sign in as another user in a fresh session (the session tracker signs a reused session out). */
    protected function actAs(User $user): static
    {
        $this->flushSession();
        app('auth')->forgetGuards();

        return $this->actingAs($user, 'backpack');
    }

    protected function superadmin(): User
    {
        return User::role('superadmin')->firstOrFail();
    }

    protected function account(array $attrs = []): WabaAccount
    {
        return WabaAccount::create($attrs + [
            'code' => 'WA'.random_int(9000, 9999), 'provider' => 'META', 'name' => 'ZQ Test Sales', 'display_phone' => '+91 90000 00000', 'phone_number_id' => 'ZQPNID'.random_int(100000, 999999),
            'waba_id' => 'ZQWABA'.random_int(100000, 999999), 'access_token' => 'test-token', 'api_version' => 'v23.0', 'is_active' => true,
        ]);
    }

    /** An APPROVED template with one body variable ({{1}}) unless given. */
    protected function template(WabaAccount $account, array $attrs = []): WabaTemplate
    {
        return WabaTemplate::create($attrs + [
            'code' => 'WT9'.random_int(10000, 99999), 'account_code' => $account->code, 'name' => 'zq_offer_'.random_int(1000, 9999), 'language' => 'en', 'category' => 'MARKETING',
            'parameter_format' => 'POSITIONAL', 'header_type' => 'NONE', 'body_text' => 'Hello {{1}}, our offer is live.',
            'body_examples' => ['Amit'], 'status' => 'APPROVED', 'meta_template_id' => 'ZQTPL'.random_int(1000, 9999),
        ]);
    }

    /** A template row of the account with the given attributes (a test code added). */
    protected function templateRow(WabaAccount $account, array $attrs): WabaTemplate
    {
        return WabaTemplate::create($attrs + ['code' => 'WT9'.random_int(10000, 99999), 'account_code' => $account->code]);
    }

    /** A conversation row of the account with the given attributes (a test code added). */
    protected function conversationRow(WabaAccount $account, array $attrs): WabaConversation
    {
        return WabaConversation::create($attrs + ['code' => 'WV9'.random_int(1000000, 9999999), 'account_code' => $account->code]);
    }

    /**
     * Fake Meta: every send returns a fresh wamid, media uploads return a media ID. `$messages` overrides the answer of
     * POST …/messages (a closure may throw, e.g. a ConnectionException).
     */
    protected function fakeMeta(?\Closure $messages = null): void
    {
        $this->messagesHandler = $messages;   // swapping the handler keeps the one fake (a second Http::fake would not win)
        if ($this->metaFaked) {
            return;
        }
        $this->metaFaked = true;
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH) ?? '';
            if (str_ends_with($path, '/media')) {
                return Http::response(['id' => 'ZQMEDIA'.(++$this->wamid)]);
            }
            if (str_ends_with($path, '/messages')) {
                if ($this->messagesHandler) {
                    return ($this->messagesHandler)($request);
                }

                return Http::response(['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.ZQ'.(++$this->wamid)]]]);
            }

            return Http::response(['error' => ['message' => 'unexpected call '.$request->url()]], 500);
        });
    }

    /** @return list<array<string, mixed>> the JSON bodies of the message sends Meta received */
    protected function sentMessages(): array
    {
        return Http::recorded(fn (Request $r) => str_ends_with(parse_url($r->url(), PHP_URL_PATH) ?? '', '/messages'))
            ->map(fn ($pair) => $pair[0]->data())->values()->all();
    }

    /** Post a webhook "messages" event: inbound messages and/or statuses for the account. */
    protected function webhook(WabaAccount $account, array $messages = [], array $statuses = [], array $contacts = []): TestResponse
    {
        return $this->postJson(route('api.waba.webhook'), ['object' => 'whatsapp_business_account', 'entry' => [[
            'id' => $account->waba_id,
            'changes' => [['field' => 'messages', 'value' => array_filter([
                'messaging_product' => 'whatsapp',
                'metadata' => ['display_phone_number' => '919000000000', 'phone_number_id' => $account->phone_number_id],
                'contacts' => $contacts,
                'messages' => $messages,
                'statuses' => $statuses,
            ])]],
        ]]]);
    }

    /** One inbound text message as Meta sends it. */
    protected function inbound(string $from, string $id, string $text = 'Interested', ?string $contextId = null): array
    {
        return array_filter([
            'from' => $from, 'id' => $id, 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => $text],
            'context' => $contextId ? ['from' => '919000000000', 'id' => $contextId] : null,
        ]);
    }

    /** A RUNNING-then-sent campaign: creates it from pasted numbers, maps {{1}} to the name and sends it now (queue: sync). */
    protected function sentCampaign(WabaAccount $account, WabaTemplate $template, string $contacts, string $name = 'ZQ Campaign'): WabaCampaign
    {
        $this->post(route('waba.campaigns.store'), ['name' => $name, 'account_code' => $account->code, 'template_code' => $template->code,
            'purpose_code' => 'NEW_ENQUIRY', 'contact_source' => 'PASTE', 'contacts_text' => $contacts])->assertRedirect();
        $campaign = WabaCampaign::query()->latest('id')->firstOrFail();
        $this->post(route('waba.campaigns.launch', $campaign->code), ['mode' => 'now'])->assertRedirect();

        return $campaign->refresh();
    }
}
