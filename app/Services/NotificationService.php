<?php

namespace App\Services;

use App\Models\IAM\UserDeviceToken;
use App\Models\User;
use App\Models\Utilities\Noty\Alert;
use App\Models\Utilities\Noty\Message;
use App\Models\Utilities\Noty\Notification;
use App\Services\Platform\Notify\NotifyService;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Legacy notification API kept as a thin adapter over the Notify platform service (DEC-061) for the
 * mobile v1 endpoints. New code uses the Notify facade. Direct messages (Message) stay here.
 *
 * Report A6: the v1 controller's lists (filters, sort, paging) and the owner checks of its read / delete actions live
 * here; the controller validates, calls one method and shapes the answer. A record that is not the caller's throws
 * `AuthorizationException` (403), a missing one `ModelNotFoundException` (404).
 *
 *   app(NotificationService::class)->notificationsFor($userId, ['type' => 'booking', 'per_page' => 20]);
 *   app(NotificationService::class)->readNotification($id, $userId);   // the notification, marked read
 */
class NotificationService
{
    /** Inject the FCM sender and the platform notify service this v1 adapter delegates to. */
    public function __construct(
        protected FirebaseService $firebaseService,
        protected NotifyService $notify,
    ) {}

    /** @param  array<string, mixed>  $extra */
    public function sendAndLogNotification(User $recipient, string $type, string $title, string $description, string $entityType, int $entityId, array $extra = []): Notification
    {
        $dispatchId = $this->send('N', $recipient, $title, $description, $entityType, $entityId, $extra + ['action' => $type]);

        return Notification::query()->where('dispatch_id', $dispatchId)->where('user_id', $recipient->id)->firstOrFail();
    }

    /**
     * @param  list<int>  $userIds
     * @param  array<string, mixed>  $extra
     * @return array<int, array<string, mixed>>
     */
    public function sendToMultipleUsers(array $userIds, string $type, string $title, string $description, string $entityType, int $entityId, array $extra = []): array
    {
        $results = [];
        foreach ($userIds as $userId) {
            try {
                $results[$userId] = ['notification' => $this->sendAndLogNotification(User::query()->findOrFail($userId), $type, $title, $description, $entityType, $entityId, $extra), 'success' => true];
            } catch (Exception $e) {
                Log::error("Failed to send notification to user {$userId}: {$e->getMessage()}");
                $results[$userId] = ['error' => $e->getMessage(), 'success' => false];
            }
        }

        return $results;
    }

    /** @param  array<string, mixed>  $extra */
    public function sendAlert(User $recipient, string $severity, string $title, string $description, string $entityType, int $entityId, array $extra = []): Alert
    {
        $dispatchId = $this->send('A', $recipient, $title, $description, $entityType, $entityId, $extra + ['severity' => $severity]);

        return Alert::query()->where('dispatch_id', $dispatchId)->where('user_id', $recipient->id)->firstOrFail();
    }

    /** @param  array<int, mixed>  $attachments */
    public function sendMessage(User $sender, User $receiver, string $messageText, string $messageType = 'text', array $attachments = []): Message
    {
        $message = $this->notify->storeMessage([   // DEC-177
            'sender_id' => $sender->id,
            'receiver_id' => $receiver->id,
            'message_text' => $messageText,
            'message_type' => $messageType,
            'attachments' => $attachments !== [] ? $attachments : null,
            'created_by' => $sender->id,
            'updated_by' => $sender->id,
        ]);

        $fcmResult = $this->firebaseService->sendToUserDevices(
            $receiver,
            ['title' => "New message from {$sender->display_name}", 'body' => mb_strimwidth($messageText, 0, 50, '...')],
            ['action' => 'open_message', 'message_id' => (string) $message->id, 'sender_id' => (string) $sender->id]
        );
        if (($fcmResult['success'] ?? 0) > 0) {
            $this->notify->markPushed($message);
        }

        return $message;
    }

    /** Mark one notification read for its user; true on success. */
    public function markAsRead(Notification $notification): bool
    {
        return $this->notify->mark((int) $notification->user_id, (string) ($notification->kind ?: 'N'), $notification->id, NotifyService::READ)->ok;
    }

    /** Mark all of the user's notifications read; returns how many were unread. */
    public function markAllAsRead(User $user): int
    {
        $count = $this->getUnreadCount($user);
        $this->notify->markAll($user->id, 'N');

        return $count;
    }

    /** The user's unread notification count. */
    public function getUnreadCount(User $user): int
    {
        return $this->notify->counts($user->id)['notifications']['unread'];
    }

    // -- v1 API reads and owner-checked actions (report A6) --

    /**
     * The user's notifications, newest first by default: `type`, `category`, `priority`, `read_status` (read / unread),
     * `sort_by` (created_at, sent_at, read_at, priority) + `sort_order`, `per_page` (20), `page`. `$unreadOnly` = the
     * unread list (no other filters, as before).
     *
     * @param  array<string, mixed>  $query
     */
    public function notificationsFor(int $userId, array $query, bool $unreadOnly = false): LengthAwarePaginator
    {
        $q = Notification::forUser($userId)->with('sender:id,username,person_code');
        if ($unreadOnly) {
            $q->unread();
        }
        $q->orderBy(...$this->sort($query, ['created_at', 'sent_at', 'read_at', 'priority']));
        if (! $unreadOnly) {
            if ($this->filled($query, 'type')) {
                $q->byType($query['type']);
            }
            if ($this->filled($query, 'category')) {
                $q->byCategory($query['category']);
            }
            if ($this->filled($query, 'priority')) {
                $q->byPriority($query['priority']);
            }
            if (($query['read_status'] ?? null) === 'unread') {
                $q->unread();
            } elseif (($query['read_status'] ?? null) === 'read') {
                $q->read();
            }
        }
        $page = $this->paginate($q, $query);
        Log::info($unreadOnly ? 'Unread notifications retrieved' : 'Notifications retrieved', ['user_id' => $userId, 'count' => $page->total(), 'timestamp' => now()->toIso8601String()]);

        return $page;
    }

    /**
     * The user's alerts: `severity`, `read_status`, `sort_by` (created_at, read_at, severity) + `sort_order`, paging.
     *
     * @param  array<string, mixed>  $query
     */
    public function alertsFor(int $userId, array $query): LengthAwarePaginator
    {
        $q = Alert::forUser($userId)->with('sender:id,username,person_code')
            ->orderBy(...$this->sort($query, ['created_at', 'read_at', 'severity']));
        if ($this->filled($query, 'severity')) {
            $q->bySeverity($query['severity']);
        }
        if (($query['read_status'] ?? null) === 'unread') {
            $q->unread();
        } elseif (($query['read_status'] ?? null) === 'read') {
            $q->where('is_read', true);
        }
        $page = $this->paginate($q, $query);
        Log::info('Alerts retrieved', ['user_id' => $userId, 'count' => $page->total(), 'timestamp' => now()->toIso8601String()]);

        return $page;
    }

    /**
     * The direct messages between the user and another user, newest first; paging as the lists.
     *
     * @param  array<string, mixed>  $query
     */
    public function conversation(int $userId, int $otherUserId, array $query): LengthAwarePaginator
    {
        $page = $this->paginate(Message::conversation($userId, $otherUserId)
            ->with(['sender:id,username,person_code,avatar', 'receiver:id,username,person_code'])
            ->orderBy('created_at', 'desc'), $query);
        Log::info('Conversation messages retrieved', ['user_id' => $userId, 'other_user_id' => $otherUserId, 'count' => $page->total(), 'timestamp' => now()->toIso8601String()]);

        return $page;
    }

    /** @return Collection<int, UserDeviceToken> the user's registered push devices, last used first */
    public function devicesOf(int $userId): Collection
    {
        return UserDeviceToken::where('user_id', $userId)->orderBy('last_used_at', 'desc')->get();
    }

    /** Remove one of the user's devices (ModelNotFoundException when it is not theirs); returns the removed row. */
    public function removeDeviceOf(int $userId, string $deviceId): UserDeviceToken
    {
        $device = UserDeviceToken::where('device_id', $deviceId)->where('user_id', $userId)->firstOrFail();
        Log::info('Unregistering device', ['device_id' => $deviceId, 'user_id' => $userId, 'timestamp' => now()->toIso8601String()]);
        $this->firebaseService->removeDevice($device);   // DEC-177: device tokens have one writer

        return $device;
    }

    /** Mark one of the user's notifications read; returns it as loaded (403 / 404 as the class says). */
    public function readNotification(int $id, int $userId): Notification
    {
        $notification = $this->owned(Notification::findOrFail($id), 'user_id', $userId, 'notification', 'read');
        Log::info('Marking notification as read', ['notification_id' => $id, 'user_id' => $userId, 'timestamp' => now()->toIso8601String()]);
        $this->notify->mark((int) $notification->user_id, (string) ($notification->kind ?: 'N'), (int) $notification->id, NotifyService::READ);   // DEC-177

        return $notification;
    }

    /** Delete one of the user's notifications (403 / 404 as the class says). */
    public function deleteOwnNotification(int $id, int $userId): void
    {
        $notification = $this->owned(Notification::findOrFail($id), 'user_id', $userId, 'notification', 'delete');
        Log::info('Deleting notification', ['notification_id' => $id, 'user_id' => $userId, 'timestamp' => now()->toIso8601String()]);
        $this->notify->deleteNotification($notification);   // DEC-177
    }

    /** Mark one of the user's alerts read; returns it as loaded (403 / 404 as the class says). */
    public function readAlert(int $id, int $userId): Alert
    {
        $alert = $this->owned(Alert::findOrFail($id), 'user_id', $userId, 'alert', 'read');
        Log::info('Marking alert as read', ['alert_id' => $id, 'user_id' => $userId, 'timestamp' => now()->toIso8601String()]);
        $this->notify->mark((int) $alert->user_id, 'A', (int) $alert->id, NotifyService::READ);   // DEC-177

        return $alert;
    }

    /** Mark a message the user received read; returns it as loaded (403 when someone else received it, 404 missing). */
    public function readMessage(int $id, int $userId): Message
    {
        $message = $this->owned(Message::findOrFail($id), 'receiver_id', $userId, 'message', 'read');
        Log::info('Marking message as read', ['message_id' => $id, 'user_id' => $userId, 'timestamp' => now()->toIso8601String()]);
        $this->notify->markMessageRead($message);   // DEC-177

        return $message;
    }

    /**
     * The record when $userId is its owner (`$column`), else a logged warning and AuthorizationException.
     *
     * @template T of Model
     *
     * @param  T  $record
     * @return T
     */
    private function owned(Model $record, string $column, int $userId, string $kind, string $action): Model
    {
        if ($record->getAttribute($column) !== $userId) {
            Log::warning("Unauthorized {$kind} {$action} attempt", [
                "{$kind}_id" => $record->getKey(), 'user_id' => $userId,
                ($column === 'receiver_id' ? 'receiver_id' : 'owner_id') => $record->getAttribute($column),
                'timestamp' => now()->toIso8601String(),
            ]);
            throw new AuthorizationException;
        }

        return $record;
    }

    /**
     * `sort_by` / `sort_order` limited to the list's own columns (BUG-217); newest first otherwise.
     *
     * @param  array<string, mixed>  $query
     * @param  list<string>  $columns
     * @return array{0: string, 1: string}
     */
    private function sort(array $query, array $columns): array
    {
        $column = in_array($query['sort_by'] ?? null, $columns, true) ? (string) $query['sort_by'] : 'created_at';
        $direction = strtolower((string) ($query['sort_order'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        return [$column, $direction];
    }

    /**
     * @param  Builder<covariant Model>  $q
     * @param  array<string, mixed>  $query
     */
    private function paginate(Builder $q, array $query): LengthAwarePaginator
    {
        return $q->paginate((int) ($query['per_page'] ?? 20), ['*'], 'page', (int) ($query['page'] ?? 1));
    }

    /** @param  array<string, mixed>  $query */
    private function filled(array $query, string $key): bool
    {
        return isset($query[$key]) && trim((string) $query[$key]) !== '';
    }

    /** @param  array<string, mixed>  $extra */
    private function send(string $kind, User $recipient, string $title, string $description, string $entityType, int $entityId, array $extra): int
    {
        $pending = $this->notify->to($recipient->id)->kind($kind)->about($entityType, $entityId)
            ->title($title)->body($description)->data(array_diff_key($extra, ['priority' => 1]))->notifySelf();
        if (isset($extra['priority'])) {
            $pending->priority((string) $extra['priority']);
        }
        $result = $pending->send();
        if (! $result->ok || ! $result->get('dispatch_id')) {
            throw new RuntimeException($result->message ?: 'Notification was not sent.');
        }

        return (int) $result->get('dispatch_id');
    }
}
