<?php

namespace App\Services\Platform\Comms;

use App\Models\User;
use App\Models\Utilities\CommHistory\CommSubscription;
use App\Models\Utilities\CommHistory\CommThread;
use App\Models\Utilities\Noty\Alert;
use App\Models\Utilities\Noty\Notification;
use App\Models\Waba\WabaConversation;
use App\Models\Waba\WabaMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * "My communications" (owner 04-10, DEC-102): one page per user with an Inbox and an Outbox, each split into channel
 * tabs. Only the signed-in user's own items are read, so every user may open it.
 *
 *   Inbox:  notifications, alerts, messages (kind M), chat (remarks by others on records the user follows),
 *           WhatsApp (customer messages in the WABA conversations the user wrote in, DEC-292).
 *   Outbox: WhatsApp sent by the user (WABA messages `sent_by` = the user's username), messages, chat remarks.
 * Mail, SMS and calls are not shown — the system does not manage them as conversations (owner 04-10).
 *
 * Counts (`counts()`): inbox = unread notifications / alerts / messages / WhatsApp (unread messages of the user's
 * conversations); outbox = failed WhatsApp sends;
 * totals per box and overall (user avatar badge).
 *
 * Every row is normalised to {when, party, subject, preview, status, unread}.
 *
 *   $comms->channels();                         // ['inbox' => ['notifications' => 'Notifications', …], 'outbox' => […]]
 *   $comms->page($userId, 'inbox', 'whatsapp'); // LengthAwarePaginator of rows
 */
class MyCommunicationsService
{
    /** @var array<string, array<string, string>> box => channel => label */
    public const CHANNELS = [
        'inbox' => ['notifications' => 'Notifications', 'alerts' => 'Alerts', 'messages' => 'Messages', 'chat' => 'Chat',
            'whatsapp' => 'WhatsApp'],
        'outbox' => ['whatsapp' => 'WhatsApp', 'messages' => 'Messages', 'chat' => 'Chat'],
    ];

    private const PER_PAGE = 25;

    /** @return array<string, array<string, string>> */
    public function channels(): array
    {
        return self::CHANNELS;
    }

    /** Whether a box (inbox / sent…) and channel combination exists on My communications. */
    public function isValid(string $box, string $channel): bool
    {
        return isset(self::CHANNELS[$box][$channel]);
    }

    /**
     * Badge counts per channel, per box and overall; computed once per request (the user menu renders on every page).
     *
     * @return array{inbox: array<string, int>, outbox: array<string, int>, inbox_total: int, outbox_total: int, total: int}
     */
    public function counts(int $userId): array
    {
        $memo = 'xl.mycomms.counts.'.$userId;
        if (request()->attributes->has($memo)) {
            return request()->attributes->get($memo);
        }
        $unread = fn ($q) => $q->where('user_id', $userId)->whereNull('archived_at')->where('is_read', false)->count();
        $inbox = [
            'notifications' => $unread(Notification::query()->where('kind', 'N')),
            'alerts' => $unread(Alert::query()),
            'messages' => $unread(Notification::query()->where('kind', 'M')),
            'chat' => 0,
            'whatsapp' => (int) WabaConversation::query()->whereIn('code', $this->waConversations($userId))->sum('unread_count'),
        ];
        $outbox = [
            'whatsapp' => $this->waSent($userId)->where('status', 'FAILED')->count(),
            'messages' => 0,
            'chat' => 0,
        ];
        $counts = ['inbox' => $inbox, 'outbox' => $outbox, 'inbox_total' => array_sum($inbox), 'outbox_total' => array_sum($outbox)];
        $counts['total'] = $counts['inbox_total'] + $counts['outbox_total'];
        request()->attributes->set($memo, $counts);

        return $counts;
    }

    /** One page of normalised rows for a box + channel (newest first). */
    public function page(int $userId, string $box, string $channel): LengthAwarePaginator
    {
        $key = "{$box}.{$channel}";
        $paginator = match ($key) {
            'inbox.notifications' => Notification::query()->where('user_id', $userId)->where('kind', 'N')->whereNull('archived_at')->latest('id')->paginate(self::PER_PAGE),
            'inbox.alerts' => Alert::query()->where('user_id', $userId)->whereNull('archived_at')->latest('id')->paginate(self::PER_PAGE),
            'inbox.messages' => Notification::query()->where('user_id', $userId)->where('kind', 'M')->whereNull('archived_at')->latest('id')->paginate(self::PER_PAGE),
            'outbox.messages' => Notification::query()->where('sender_id', $userId)->where('kind', 'M')->latest('id')->paginate(self::PER_PAGE),
            'inbox.chat' => CommThread::query()->where('kind', 'REMARK')->where('actor_id', '!=', $userId)
                ->whereIn('comm_master_id', CommSubscription::query()->where('user_id', $userId)->select('comm_master_id'))
                ->latest('id')->paginate(self::PER_PAGE),
            'outbox.chat' => CommThread::query()->where('kind', 'REMARK')->where('actor_id', $userId)->latest('id')->paginate(self::PER_PAGE),
            'inbox.whatsapp' => WabaMessage::query()->with('conversation')->where('direction', 'IN')->whereIn('conversation_code', $this->waConversations($userId))->latest('id')->paginate(self::PER_PAGE),
            'outbox.whatsapp' => $this->waSent($userId)->with('conversation')->latest('id')->paginate(self::PER_PAGE),
            default => new LengthAwarePaginator([], 0, self::PER_PAGE),
        };

        $names = $this->userNames($paginator->getCollection(), $key);
        $paginator->setCollection($paginator->getCollection()->map(fn ($row) => $this->normalise($key, $row, $names)));

        return $paginator;
    }

    /**
     * WhatsApp messages the user sent (WABA messages carry the username, DEC-291).
     *
     * @return Builder<WabaMessage>
     */
    private function waSent(int $userId): Builder
    {
        return WabaMessage::query()->where('direction', 'OUT')->where('sent_by', (string) User::query()->whereKey($userId)->value('username'));
    }

    /**
     * The WABA conversations the user wrote in.
     *
     * @return Builder<WabaMessage>
     */
    private function waConversations(int $userId): Builder
    {
        return $this->waSent($userId)->select('conversation_code')->distinct();
    }

    /**
     * Display names of the other party, keyed by user id.
     *
     * @param  Collection<int, mixed>  $rows
     * @return array<int, string>
     */
    private function userNames(Collection $rows, string $key): array
    {
        $ids = $rows->map(fn ($r) => match (true) {
            str_ends_with($key, '.chat') => $r->actor_id,
            $key === 'outbox.messages' => $r->user_id,
            in_array($key, ['inbox.notifications', 'inbox.alerts', 'inbox.messages'], true) => $r->sender_id,
            default => null,
        })->filter()->unique()->values()->all();

        return $ids === [] ? [] : User::query()->whereIn('id', $ids)->get()
            ->mapWithKeys(fn (User $u) => [$u->id => (string) ($u->display_name ?? $u->getAttribute('username'))])->all();
    }

    /**
     * @param  array<int, string>  $names
     * @return array{when: mixed, party: string, subject: string, preview: string, status: string, unread: bool}
     */
    private function normalise(string $key, $row, array $names): array
    {
        $name = fn ($id) => $id ? ($names[$id] ?? "User #{$id}") : 'System';

        return match (true) {
            in_array($key, ['inbox.notifications', 'inbox.alerts', 'inbox.messages'], true) => [
                'when' => $row->created_at, 'party' => $name($row->sender_id), 'subject' => (string) $row->title,
                'preview' => (string) $row->description, 'status' => $row->is_read ? 'Read' : 'Unread', 'unread' => ! $row->is_read],
            $key === 'outbox.messages' => [
                'when' => $row->created_at, 'party' => $name($row->user_id), 'subject' => (string) $row->title,
                'preview' => (string) $row->description, 'status' => $row->is_read ? 'Read' : 'Delivered', 'unread' => false],
            str_ends_with($key, '.chat') => [
                'when' => $row->created_at, 'party' => $name($row->actor_id), 'subject' => (string) ($row->title ?? 'Remark'),
                'preview' => (string) $row->body, 'status' => $row->is_internal ? 'Internal' : '', 'unread' => false],
            $key === 'inbox.whatsapp' => [
                'when' => $row->created_at, 'party' => (string) ($row->conversation?->displayName() ?? ''), 'subject' => ucfirst((string) $row->type),
                'preview' => $row->preview(), 'status' => 'Received', 'unread' => false],
            $key === 'outbox.whatsapp' => [
                'when' => $row->created_at, 'party' => (string) ($row->conversation?->displayName() ?? ''),
                'subject' => ucfirst((string) $row->type), 'preview' => $row->preview(), 'status' => (string) $row->status,
                'unread' => $row->status === 'FAILED'],
            default => ['when' => $row->created_at ?? null, 'party' => '', 'subject' => '', 'preview' => '', 'status' => '', 'unread' => false],
        };
    }
}
