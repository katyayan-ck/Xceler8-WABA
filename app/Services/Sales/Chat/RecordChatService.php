<?php

declare(strict_types=1);

namespace App\Services\Sales\Chat;

use App\Models\CRM\Enquiry;
use App\Models\CRM\OtfBooking;
use App\Models\CRM\Quotation;
use App\Models\Module\Booking\Booking;
use App\Models\User;
use App\Models\Waba\WabaAccount;
use App\Models\Waba\WabaConversation;
use App\Models\Waba\WabaMessage;
use App\Services\EnquiryReferenceService;
use App\Services\Platform\Chat\ChatService;
use App\Services\Sales\Enquiry\EnquiryTeamAccessService;
use App\Services\Waba\WabaInboxService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * DEC-319: the floating chat window of the sales record pages — which record a page shows (from its route), who may open
 * the window, and what its WhatsApp and Internal tabs hold.
 *
 * Records: ENQUIRY (`sales.enquiry.*`), OTF (`sales.enquiry.otf.*`), QUOTE (`sales.quotation.*`), BOOKING
 * (`sales.booking.*`), each with a route `{id}`. The customer is the record's enquiry (its mobile and name). The window
 * opens when the user may see the record (`ChatService::canView()`) and, when the record has an enquiry, its team
 * (DEC-317); the WhatsApp tab also needs `waba.winb.mg` and shows only the conversations of the inbox rule.
 *
 *   $ctx = app(RecordChatService::class)->forRoute('sales.booking.show', ['id' => 42]);   // ['type' => 'BOOKING', 'id' => 42]
 *   $panel = app(RecordChatService::class)->panel(backpack_user(), 'BOOKING', 42);
 */
class RecordChatService
{
    /** Entity code => model, for the records that carry the window. */
    public const TYPES = ['ENQUIRY' => Enquiry::class, 'OTF' => OtfBooking::class, 'QUOTE' => Quotation::class, 'BOOKING' => Booking::class];

    /** Route-name prefixes (most specific first) => entity code. */
    private const ROUTES = ['sales.enquiry.otf.' => 'OTF', 'sales.enquiry.' => 'ENQUIRY', 'sales.quotation.' => 'QUOTE', 'sales.booking.' => 'BOOKING'];

    /** Routes of those prefixes that are not a record page. */
    private const NOT_RECORDS = ['sales.enquiry.import.'];

    /** Messages shown when the WhatsApp tab opens (newest). */
    public const THREAD_LIMIT = 100;

    /** Inject the collaborators. */
    public function __construct(
        private readonly ChatService $chat,
        private readonly EnquiryTeamAccessService $team,
        private readonly EnquiryReferenceService $references,
        private readonly WabaInboxService $inbox,
    ) {}

    /**
     * The record a page shows, from its route name and parameters, or null when it is not a sales record page.
     *
     * @param  array<string, mixed>  $parameters
     * @return array{type: string, id: int}|null
     */
    public function forRoute(?string $routeName, array $parameters): ?array
    {
        $id = $parameters['id'] ?? null;
        if ($routeName === null || ! is_scalar($id) || ! ctype_digit((string) $id)) {
            return null;
        }
        foreach (self::NOT_RECORDS as $prefix) {
            if (str_starts_with($routeName, $prefix)) {
                return null;
            }
        }
        foreach (self::ROUTES as $prefix => $type) {
            if (str_starts_with($routeName, $prefix)) {
                return ['type' => $type, 'id' => (int) $id];
            }
        }

        return null;
    }

    /**
     * What the layout needs to mount the bubble on this page — the record, the window's URL and (DEC-333) the unread
     * customer messages of its visible WhatsApp conversations for the bubble's badge — or null (not a sales record page,
     * record not found, or the user may not open its chat).
     *
     * @param  array<string, mixed>  $parameters
     * @return array{type: string, id: int, url: string, unread: int}|null
     */
    public function mount(User $user, ?string $routeName, array $parameters): ?array
    {
        $ctx = $this->forRoute($routeName, $parameters);
        $record = $ctx ? $this->record($ctx['type'], $ctx['id']) : null;
        if (! $ctx || ! $record || ! $this->canOpen($user, $record)) {
            return null;
        }

        $mobile = $this->mobileOf($record);
        $unread = $mobile !== null && $user->can('waba.winb.mg') ? (int) $this->visibleConversations($user, $mobile)->sum('unread_count') : 0;

        return $ctx + ['url' => route('sales.chat.panel', [$ctx['type'], $ctx['id']]), 'unread' => $unread];
    }

    /** The customer's 10-digit mobile from the record's enquiry (+91 / 91 removed), or null. */
    public function mobileOf(Model $record): ?string
    {
        $mobile = (string) preg_replace('/\D+/', '', (string) $this->enquiryOf($record)?->mobile);
        $mobile = strlen($mobile) === 12 && str_starts_with($mobile, '91') ? substr($mobile, 2) : $mobile;

        return strlen($mobile) === 10 ? $mobile : null;
    }

    /**
     * The WhatsApp conversations of a customer mobile the user may see (the inbox rule, DEC-317), newest first.
     *
     * @return Builder<WabaConversation>
     */
    private function visibleConversations(User $user, string $mobile): Builder
    {
        return $this->team->scopeConversations(WabaConversation::query(), $user)
            ->whereIn('phone', ['91'.$mobile, $mobile])->orderByDesc('last_message_at')->orderByDesc('id');
    }

    /** The record of a type and id within the user's data scope, or null. */
    public function record(string $type, int $id): ?Model
    {
        $class = self::TYPES[strtoupper($type)] ?? null;

        return $class ? $class::query()->find($id) : null;
    }

    /** The record's enquiry (the customer), or null. */
    public function enquiryOf(Model $record): ?Enquiry
    {
        $id = match (true) {
            $record instanceof Enquiry => (int) $record->getKey(),
            $record instanceof Quotation => (int) $record->getAttribute('enquiry_no'),
            $record instanceof Booking => (int) ($record->getAttribute('enquiry_id') ?: $this->references->fromReference($record->getAttribute('enq_no'))),
            $record instanceof OtfBooking => (int) $this->references->fromReference($record->getAttribute('x8_enq_no')),
            default => 0,
        };
        if ($record instanceof Enquiry) {
            return $record;
        }

        return $id > 0 ? Enquiry::withoutDataScope()->find($id) : null;
    }

    /** Whether the user may open the record's chat window (record access + the enquiry team, DEC-317). */
    public function canOpen(User $user, Model $record): bool
    {
        if (! $this->chat->canView($record, (int) $user->id)) {
            return false;
        }
        $enquiry = $this->enquiryOf($record);

        return $enquiry === null || $this->team->canSee($user, $enquiry);
    }

    /**
     * Everything the window shows, for a user allowed to open it.
     *
     * @return array{type: string, id: int, title: string, customer: array{name: ?string, mobile: ?string},
     *     internal: array{ref_type: ?string, remarks: list<array<string, mixed>>},
     *     whatsapp: array{allowed: bool, reason: ?string, phone: ?string, conversation: ?WabaConversation, messages: Collection<int, WabaMessage>,
     *         window_open: bool, templates: list<array<string, mixed>>, accounts: array<string, string>, others: list<string>}}|null
     */
    public function panel(User $user, string $type, int $id): ?array
    {
        $record = $this->record($type, $id);
        if (! $record || ! $this->canOpen($user, $record)) {
            return null;
        }
        $enquiry = $this->enquiryOf($record);
        $mobile = (string) $this->mobileOf($record);
        $name = $enquiry?->name ?: ($record->getAttribute('customer_name') ?: null);
        $whatsapp = $this->whatsapp($user, $mobile);
        if ($whatsapp['conversation'] !== null) {
            $this->inbox->markRead($whatsapp['conversation']);   // DEC-333: opening the window reads the chat (as the inbox does)
        }

        return [
            'type' => strtoupper($type),
            'id' => $id,
            'title' => $this->title(strtoupper($type), $record),
            'customer' => ['name' => $name, 'mobile' => $mobile !== '' ? $mobile : null],
            'internal' => [
                'ref_type' => $this->chat->refType($record),
                'remarks' => $this->chat->timeline($record, (int) $user->id)['remarks'],
            ],
            'whatsapp' => $whatsapp,
        ];
    }

    /** The window's title, e.g. "Booking #42". */
    private function title(string $type, Model $record): string
    {
        $label = (string) (config('platform.entities.'.$type.'.label') ?? ucfirst(strtolower($type)));

        return $record instanceof Enquiry ? $this->references->toReference((int) $record->getKey()) : $label.' #'.$record->getKey();
    }

    /**
     * The WhatsApp tab: the newest visible conversation of the customer's number and its latest messages.
     *
     * @return array{allowed: bool, reason: ?string, phone: ?string, conversation: ?WabaConversation, messages: Collection<int, WabaMessage>,
     *     window_open: bool, templates: list<array<string, mixed>>, accounts: array<string, string>, others: list<string>}
     */
    private function whatsapp(User $user, string $mobile): array
    {
        $empty = ['allowed' => false, 'reason' => null, 'phone' => $mobile !== '' ? '91'.$mobile : null, 'conversation' => null,
            'messages' => collect(), 'window_open' => false, 'templates' => [], 'accounts' => [], 'others' => []];
        if (! $user->can('waba.winb.mg')) {
            return ['reason' => 'You do not have the WhatsApp inbox right (waba.winb.mg).'] + $empty;
        }
        if ($mobile === '') {
            return ['allowed' => true, 'reason' => 'This record has no valid customer mobile.'] + $empty;
        }
        $conversations = $this->visibleConversations($user, $mobile)->with('account:id,code,name')->get();
        $conversation = $conversations->first();
        $accounts = WabaAccount::query()->where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn (WabaAccount $a) => [$a->code => $a->label()])->all();

        return [
            'allowed' => true,
            'reason' => $conversation === null && $accounts === [] ? 'No active WhatsApp account.' : null,
            'phone' => '91'.$mobile,
            'conversation' => $conversation,
            'messages' => $conversation
                ? WabaMessage::query()->with('campaign:id,code,name')->where('conversation_code', $conversation->code)->orderByDesc('id')->limit(self::THREAD_LIMIT)->get()->reverse()->values()
                : collect(),
            'window_open' => (bool) $conversation?->windowOpen(),
            'templates' => $conversation ? $this->inbox->templateOptions($conversation->account_code) : [],
            'accounts' => $accounts,
            'others' => $conversations->skip(1)->pluck('code')->values()->all(),
        ];
    }
}
