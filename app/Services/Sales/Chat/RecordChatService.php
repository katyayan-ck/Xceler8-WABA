<?php

declare(strict_types=1);

namespace App\Services\Sales\Chat;

use App\Exceptions\Waba\WabaApiException;
use App\Models\CRM\Enquiry;
use App\Models\CRM\OtfBooking;
use App\Models\CRM\Quotation;
use App\Models\Module\Booking\Booking;
use App\Models\Sales\SalesChatRead;
use App\Models\User;
use App\Models\Utilities\CommHistory\CommMaster;
use App\Models\Utilities\CommHistory\CommThread;
use App\Models\Waba\WabaAccount;
use App\Models\Waba\WabaConversation;
use App\Models\Waba\WabaMessage;
use App\Services\EnquiryReferenceService;
use App\Services\OrgService;
use App\Services\Platform\Chat\ChatService;
use App\Services\Sales\Enquiry\EnquiryTeamAccessService;
use App\Services\Waba\WabaInboxService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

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
     * @return array{type: string, id: int, url: string, unread: int, mentions: int, unread_url: string, seen_url: string}|null
     */
    public function mount(User $user, ?string $routeName, array $parameters): ?array
    {
        $ctx = $this->forRoute($routeName, $parameters);
        $record = $ctx ? $this->record($ctx['type'], $ctx['id']) : null;
        if (! $ctx || ! $record || ! $this->canOpen($user, $record)) {
            return null;
        }

        $counts = $this->unreadOf($user, $record);

        return $ctx + ['url' => route('sales.chat.panel', [$ctx['type'], $ctx['id']]), 'unread' => $counts['total'], 'mentions' => $counts['mentions'],
            'unread_url' => route('sales.chat.unread', [$ctx['type'], $ctx['id']]), 'seen_url' => route('sales.chat.seen', [$ctx['type'], $ctx['id']])];
    }

    /**
     * DEC-357 / DEC-360: what this user has not seen in a record's chat, for the bubble's live badge — or null when the
     * record is not found or the user may not open its chat.
     *
     *   app(RecordChatService::class)->unread(backpack_user(), 'ENQUIRY', 1042);   // ['whatsapp' => 2, 'team' => 1, 'mentions' => 1, 'total' => 3]
     *
     * @return array{whatsapp: int, team: int, mentions: int, total: int}|null
     */
    public function unread(User $user, string $type, int $id): ?array
    {
        $record = $this->record($type, $id);

        return $record && $this->canOpen($user, $record) ? $this->unreadOf($user, $record) : null;
    }

    /**
     * DEC-360: the user has now seen one tab (`WA` or `TEAM`) of a record's chat — moves only this user's read marker.
     * Answers false when the record is not found or the user may not open its chat.
     *
     *   app(RecordChatService::class)->markSeen(backpack_user(), 'ENQUIRY', 1042, 'TEAM');
     */
    public function markSeen(User $user, string $type, int $id, string $tab): bool
    {
        $record = $this->record($type, $id);
        if (! $record || ! $this->canOpen($user, $record) || ! in_array(strtoupper($tab), self::READ_TABS, true)) {
            return false;
        }
        $this->touchRead($user, strtoupper($type), $id, strtoupper($tab));

        return true;
    }

    /** DEC-360: the tabs with a per-user read marker. */
    public const READ_TABS = ['WA', 'TEAM'];

    /** DEC-360: with no read marker yet, only messages of the last this-many days count as unseen. */
    public const UNSEEN_DAYS = 7;

    /**
     * DEC-360: what this user has not seen in the record's chat — customer WhatsApp messages (inbound, visible
     * conversations, `waba.winb.mg`) after the user's WA marker, and Internal Chat messages of others the user may see (DEC-317)
     * after the TEAM marker, with the ones that @mention the user.
     *
     * @return array{whatsapp: int, team: int, mentions: int, total: int}
     */
    private function unreadOf(User $user, Model $record): array
    {
        $type = (string) array_search($record::class, self::TYPES, true);
        $seen = SalesChatRead::query()->where('user_id', $user->id)->where('record_type', $type)->where('record_id', $record->getKey())->pluck('seen_at', 'tab');
        $floor = now()->subDays(self::UNSEEN_DAYS);
        $since = fn (string $tab) => isset($seen[$tab]) ? max(Carbon::parse($seen[$tab]), $floor) : $floor;

        $whatsapp = 0;
        $mobile = $this->mobileOf($record);
        if ($mobile !== null && $user->can('waba.winb.mg')) {
            $codes = $this->visibleConversations($user, $mobile)->pluck('code');
            $whatsapp = $codes->isEmpty() ? 0 : WabaMessage::query()->whereIn('conversation_code', $codes)->where('direction', 'IN')
                ->where('created_at', '>', $since('WA'))->count();
        }

        $team = 0;
        $mentions = 0;
        $master = CommMaster::query()->where('entityable_type', $record::class)->where('entityable_id', $record->getKey())->value('id');
        if ($master !== null) {
            $notes = CommThread::query()->where('comm_master_id', $master)->where('kind', ChatService::REMARK)
                ->where('actor_id', '!=', $user->id)->where('created_at', '>', $since('TEAM'));
            if (! $user->can('utl.chat.moderate')) {
                // DEC-317: an internal note is seen by everyone above its writer on the reporting chain
                $notes->where(fn (Builder $q) => $q->where('is_internal', false)->orWhereIn('actor_id', OrgService::teamOf($user)['ids']));
            }
            $team = (clone $notes)->count();
            $username = trim((string) $user->username);
            $mentions = $team > 0 && $username !== '' ? (clone $notes)->where('body', 'like', '%@'.str_replace(['%', '_'], ['\%', '\_'], $username).'%')->count() : 0;
        }

        return ['whatsapp' => $whatsapp, 'team' => $team, 'mentions' => $mentions, 'total' => $whatsapp + $team];
    }

    /** DEC-360: the one writer of `xlr8_sales_chat_reads` — set the user's marker of a record tab to now. */
    private function touchRead(User $user, string $type, int $id, string $tab): void
    {
        SalesChatRead::query()->updateOrCreate(['user_id' => $user->id, 'record_type' => $type, 'record_id' => $id, 'tab' => $tab], ['seen_at' => now()]);
    }

    /**
     * DEC-357: who the user may @mention in the record's Internal Chat (DEC-363: not in the WhatsApp tab) — their upline and downline, and the record's owners
     * (consultant, CRE, CRM) with their upline; active users only, the user left out, sorted by name. `username` is what
     * the text stores (`@username`, read by `ChatService` to notify, FRS CHAT-08).
     *
     *   app(RecordChatService::class)->mentionables(backpack_user(), $enquiry);
     *   // [['username' => 'bmpl-0557', 'name' => 'Ravi Kumar', 'designation' => 'Sales Manager', 'initials' => 'RK'], …]
     *
     * @return list<array{username: string, name: string, designation: ?string, initials: string}>
     */
    public function mentionables(User $user, Model $record): array
    {
        $usernames = [];
        $add = function (?string $username) use (&$usernames): void {
            if (is_string($username) && trim($username) !== '') {
                $usernames[strtolower(trim($username))] = true;
            }
        };
        if ($user->username) {
            foreach (OrgService::getUpline((string) $user->username) as $node) {
                $add($node['username'] ?? null);
            }
            foreach (OrgService::getDownline((string) $user->username, true) as $node) {
                $add($node['username'] ?? null);
            }
        }
        $enquiry = $this->enquiryOf($record);
        $codes = $enquiry ? $this->team->ownerCodes($enquiry) : [];
        if ($codes !== []) {
            $owners = User::query()->where('is_active', 1)
                ->where(fn (Builder $q) => $q->whereIn('emp_code', $codes)->orWhereIn('person_code', $codes))->pluck('username');
            foreach ($owners as $owner) {
                $add((string) $owner);
                foreach (OrgService::getUpline((string) $owner) as $node) {
                    $add($node['username'] ?? null);
                }
            }
        }
        unset($usernames[strtolower((string) $user->username)]);
        if ($usernames === []) {
            return [];
        }

        return User::query()->where('is_active', 1)->whereIn('username', array_keys($usernames))->get()
            ->map(fn (User $u) => [
                'username' => (string) $u->username,
                'name' => (string) ($u->display_name ?: $u->username),
                'designation' => $u->primary_designation,
                'initials' => (string) ($u->avatar_initials ?: '?'),
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    /**
     * DEC-357: the display names of the users @mentioned in some texts, by lower-case username (one query), for
     * `mentionHtml()`.
     *
     * @param  iterable<?string>  $texts
     * @return array<string, string>
     */
    public function mentionNames(iterable $texts): array
    {
        $found = [];
        foreach ($texts as $text) {
            if (is_string($text) && preg_match_all('/@([A-Za-z0-9._\-]+)/', $text, $m)) {
                foreach ($m[1] as $username) {
                    $found[strtolower($username)] = true;
                }
            }
        }

        return $found === [] ? [] : User::query()->whereIn('username', array_keys($found))->get()
            ->mapWithKeys(fn (User $u) => [strtolower((string) $u->username) => (string) ($u->display_name ?: $u->username)])->all();
    }

    /**
     * DEC-357: a chat text as safe HTML with each `@username` of a known user shown as a highlighted `@Name` (the stored
     * text keeps `@username`); unknown words stay as typed. The display name is escaped too: it is free text (BUG-348).
     *
     * @param  array<string, string>  $names  lower-case username => display name (`mentionNames()`)
     */
    public static function mentionHtml(?string $text, array $names): string
    {
        return (string) preg_replace_callback('/@([A-Za-z0-9._\-]+)/', function (array $m) use ($names): string {
            $name = $names[strtolower($m[1])] ?? null;

            return $name === null ? $m[0] : '<span class="xl-mention" title="@'.$m[1].'">@'.e($name).'</span>';
        }, e((string) $text));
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
     *     whatsapp: array{allowed: bool, reason: ?string, phone: ?string, conversation: ?WabaConversation, notes: list<array<string, mixed>>,
     *         messages: Collection<int, WabaMessage>, window_open: bool, templates: list<array<string, mixed>>,
     *         start_templates: array<string, list<array<string, mixed>>>, accounts: array<string, string>, others: list<string>},
     *     mentionables: list<array{username: string, name: string, designation: ?string, initials: string}>,
     *     mention_names: array<string, string>}|null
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
        // DEC-358: the default first-message template of this screen / segment is listed first (preselected)
        $default = $this->firstTemplate(strtoupper($type), $enquiry?->segment_code);
        $whatsapp['templates'] = $this->defaultFirst($whatsapp['templates'], $default);
        $whatsapp['start_templates'] = array_map(fn (array $list) => $this->defaultFirst($list, $default), $whatsapp['start_templates']);
        if ($whatsapp['conversation'] !== null) {
            $this->inbox->markRead($whatsapp['conversation']);   // DEC-333: opening the window reads the chat (as the inbox does)
            // DEC-357: the WhatsApp chat's internal notes (WA_CHAT, as the inbox) are shown in the thread between the messages
            $whatsapp['notes'] = $this->chat->timeline($whatsapp['conversation'], (int) $user->id)['remarks'];
        }
        $remarks = $this->chat->timeline($record, (int) $user->id)['remarks'];
        // DEC-360: what this user had not seen (the Internal Chat tab's badge); opening the window shows the Chat tab → seen
        $unread = $this->unreadOf($user, $record);
        $this->touchRead($user, strtoupper($type), $id, 'WA');

        return [
            'unread' => $unread,
            'type' => strtoupper($type),
            'id' => $id,
            'title' => $this->title(strtoupper($type), $record),
            'customer' => ['name' => $name, 'mobile' => $mobile !== '' ? $mobile : null],
            'internal' => [
                'ref_type' => $this->chat->refType($record),
                'remarks' => $remarks,
            ],
            'whatsapp' => $whatsapp,
            'mentionables' => $this->mentionables($user, $record),
            // DEC-363: @mentions live only in the Internal Chat (the WhatsApp chat's notes are shown as typed)
            'mention_names' => $this->mentionNames(array_column($remarks, 'body')),
        ];
    }

    /**
     * DEC-358 (to-do 1.128): the default first-message template (name or code) for a screen and segment, from the
     * setting `whatsapp.first_templates`; the most specific key wins: `TYPE.SEGMENT`, `SEGMENT`, `TYPE`, `*`.
     *
     *   app(RecordChatService::class)->firstTemplate('ENQUIRY', 'PV');   // 'enquiry_welcome_hi' or null
     */
    public function firstTemplate(string $type, ?string $segment): ?string
    {
        $map = setting('whatsapp.first_templates', []);
        if (! is_array($map)) {
            return null;
        }
        $map = array_change_key_case($map, CASE_UPPER);
        $type = strtoupper($type);
        $segment = strtoupper(trim((string) $segment));
        $keys = $segment !== '' ? [$type.'.'.$segment, $segment, $type, '*'] : [$type, '*'];
        foreach ($keys as $key) {
            $value = trim((string) ($map[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * The template list with the default (matched on name or code, case ignored) moved to the top and marked
     * `default`; unchanged when it is not approved on that account.
     *
     * @param  list<array<string, mixed>>  $templates
     * @return list<array<string, mixed>>
     */
    private function defaultFirst(array $templates, ?string $default): array
    {
        if ($default === null) {
            return $templates;
        }
        $wanted = strtolower($default);
        foreach ($templates as $i => $t) {
            if (strtolower((string) $t['code']) === $wanted || strtolower((string) $t['name']) === $wanted) {
                unset($templates[$i]);

                return [['default' => true] + $t, ...array_values($templates)];
            }
        }

        return $templates;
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
     * DEC-357: with no conversation yet, `start_templates` holds each active account's approved templates, so the first
     * template is chosen and sent from the window (`start()`).
     *
     * @return array{allowed: bool, reason: ?string, phone: ?string, conversation: ?WabaConversation, notes: list<array<string, mixed>>,
     *     messages: Collection<int, WabaMessage>, window_open: bool, templates: list<array<string, mixed>>,
     *     start_templates: array<string, list<array<string, mixed>>>, accounts: array<string, string>, others: list<string>}
     */
    private function whatsapp(User $user, string $mobile): array
    {
        $empty = ['allowed' => false, 'reason' => null, 'phone' => $mobile !== '' ? '91'.$mobile : null, 'conversation' => null, 'notes' => [],
            'messages' => collect(), 'window_open' => false, 'templates' => [], 'start_templates' => [], 'accounts' => [], 'others' => []];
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
            'notes' => [],
            'messages' => $conversation
                ? WabaMessage::query()->with('campaign:id,code,name')->where('conversation_code', $conversation->code)->orderByDesc('id')->limit(self::THREAD_LIMIT)->get()->reverse()->values()
                : collect(),
            'window_open' => (bool) $conversation?->windowOpen(),
            'templates' => $conversation ? $this->inbox->templateOptions($conversation->account_code) : [],
            'start_templates' => $conversation ? [] : collect(array_keys($accounts))->mapWithKeys(fn (string $code) => [$code => $this->inbox->templateOptions($code)])->all(),
            'accounts' => $accounts,
            'others' => $conversations->skip(1)->pluck('code')->values()->all(),
        ];
    }

    /**
     * DEC-357 (to-do 1.126): start the customer's WhatsApp chat from the window in one step — open the conversation on
     * the chosen account and send the first (approved) template, with its header file for a picture / document
     * template. Answers the conversation; refuses a user who may not open the record or use the inbox.
     *
     *   app(RecordChatService::class)->start(backpack_user(), 'ENQUIRY', 1042, 'SLS-PV', 'TPL-0003', ['body.1' => 'Amit']);
     *
     * @param  array<string, string>  $values  template variables (`body.1` …)
     *
     * @throws ValidationException no customer mobile, unknown account, not allowed, or a template problem
     * @throws WabaApiException WhatsApp refused the template
     */
    public function start(User $user, string $type, int $id, string $accountCode, string $templateCode, array $values = [], ?UploadedFile $headerFile = null): WabaConversation
    {
        $record = $this->record($type, $id);
        if (! $record || ! $this->canOpen($user, $record) || ! $user->can('waba.winb.mg')) {
            throw ValidationException::withMessages(['account_code' => 'You may not start a WhatsApp chat on this record.']);
        }
        $mobile = $this->mobileOf($record);
        $account = WabaAccount::query()->where('is_active', true)->where('code', $accountCode)->first();
        if ($mobile === null || $account === null) {
            throw ValidationException::withMessages(['account_code' => $mobile === null ? 'This record has no valid customer mobile.' : 'Pick an active WhatsApp account.']);
        }
        $name = $this->enquiryOf($record)?->name;
        $conversation = $this->inbox->conversation($account, '91'.$mobile, is_string($name) && $name !== '' ? $name : null);
        $this->inbox->sendTemplate($conversation, $templateCode, $values, (int) $user->id, $headerFile);

        return $conversation;
    }
}
