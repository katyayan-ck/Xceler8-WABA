<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\BaseController;
use App\Http\Resources\AlertResource;
use App\Http\Resources\MessageResource;
use App\Http\Resources\NotificationResource;
use App\Models\IAM\UserDeviceToken;
use App\Models\User;
use App\Models\Utilities\Noty\Alert;
use App\Models\Utilities\Noty\Message;
use App\Models\Utilities\Noty\Notification;
use App\Services\FirebaseService;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Log;
use Throwable;

class NotificationController extends BaseController
{
    /**
     * Constructor with service injection
     */
    public function __construct(
        private NotificationService $notificationService,
        private FirebaseService $firebaseService
    ) {
        // Auth is applied by the auth:sanctum route group; controller-level
        // middleware() no longer exists in Laravel 11+ (BUG-159).
    }

    /**
     * Register device FCM token
     *
     * Registers a new device with FCM token for push notifications.
     * Each device must have a unique device_id. Multiple devices per user allowed.
     * Device metadata can include additional info like OS version, app version, etc.
     */
    public function registerDevice(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                // BUG-210: no unique rule â€” the table it named did not exist (every call was a 500), and registering the
                // same device again must refresh its push token (FirebaseService::registerDeviceToken upserts)
                'device_id' => 'required|string|max:255',
                'device_name' => 'required|string|max:255',
                'platform' => 'required|string|in:android,Android,ios,iOS,web,Web',
                'platform_version' => 'string|max:50',
                'fcm_token' => 'required|string|max:255',
                'metadata' => 'array',
            ]);

            Log::info('Registering device', [
                'user_id' => auth('sanctum')->id(),
                'device_id' => $validated['device_id'],
                'platform' => $validated['platform'],
                'timestamp' => now()->toIso8601String(),
            ]);

            $device = $this->firebaseService->registerDeviceToken(
                auth('sanctum')->user(),
                $validated['device_id'],
                $validated['device_name'],
                strtolower($validated['platform']),
                $validated['fcm_token'],
                $validated['metadata'] ?? []
            );

            Log::info('Device registered successfully', [
                'device_id' => $device->id,
                'user_id' => auth('sanctum')->id(),
                'timestamp' => now()->toIso8601String(),
            ]);

            $this->logAudit(
                'register',
                'UserDeviceToken',
                $validated,
                $device->id,
                'success'
            );

            return $this->successResponse(
                $device,
                'Device registered',
                201
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Register Device Token', [
                'device_id' => $request->device_id,
                'user_id' => auth('sanctum')->id(),
            ]);
        }
    }

    /**
     * Unregister device
     *
     * Removes a device and its FCM token.
     * The device will no longer receive push notifications.
     */
    public function unregisterDevice(string $deviceId): JsonResponse
    {
        try {
            $device = UserDeviceToken::where('device_id', $deviceId)
                ->where('user_id', auth('sanctum')->id())
                ->firstOrFail();

            Log::info('Unregistering device', [
                'device_id' => $deviceId,
                'user_id' => auth('sanctum')->id(),
                'timestamp' => now()->toIso8601String(),
            ]);

            $device->delete();

            $this->logAudit(
                'unregister',
                'UserDeviceToken',
                [],
                $device->id,
                'success'
            );

            return $this->successResponse(
                null,
                'Device unregistered',
                200
            );
        } catch (ModelNotFoundException $e) {
            return $this->notFoundResponse('Device', $deviceId);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Unregister Device', [
                'device_id' => $deviceId,
                'user_id' => auth('sanctum')->id(),
            ]);
        }
    }

    /**
     * Get user devices
     *
     * Retrieves list of registered devices for the authenticated user.
     */
    public function getUserDevices(Request $request): JsonResponse
    {
        try {
            $devices = UserDeviceToken::where('user_id', auth('sanctum')->id())
                ->orderBy('last_used_at', 'desc')
                ->get();

            return $this->successResponse(
                $devices,
                'User devices retrieved',
                200
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Get User Devices', [
                'user_id' => auth('sanctum')->id(),
            ]);
        }
    }

    /**
     * Revoke (deactivate) every push-device token of the current user.
     * Route POST /devices/revoke-all existed without this method (DEC-020).
     */
    public function revokeAllDevices(Request $request): JsonResponse
    {
        try {
            $count = $this->firebaseService->revokeAllUserDevices(auth('sanctum')->user());

            return $this->successResponse(['revoked' => $count], 'All devices revoked', 200);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Revoke All Devices', [
                'user_id' => auth('sanctum')->id(),
            ]);
        }
    }

    /**
     * The list's sort column and direction from `sort_by` / `sort_order`, limited to the given columns and asc / desc
     * (BUG-217: raw values reached orderBy() and an unknown one was a 500). Anything else â†’ newest first.
     *
     * @param  list<string>  $columns
     * @return array{0: string, 1: string}
     */
    private function sortFor(Request $request, array $columns): array
    {
        $column = in_array($request->get('sort_by'), $columns, true) ? $request->get('sort_by') : 'created_at';
        $direction = strtolower((string) $request->get('sort_order', 'desc')) === 'asc' ? 'asc' : 'desc';

        return [$column, $direction];
    }

    /**
     * Get notifications
     *
     * Retrieves paginated list of notifications for the authenticated user.
     * Supports pagination and sorting.
     *
     * Pagination Parameters:
     * - page: Current page number (default: 1)
     * - per_page: Items per page (default: 20, max: 100)
     * - sort_by: Field to sort by (default: created_at)
     * - sort_order: asc or desc (default: desc)
     * - type: Filter by notification type
     * - category: Filter by category
     * - priority: Filter by priority
     * - read_status: all/read/unread (default: all)
     */
    public function getNotifications(Request $request): JsonResponse
    {
        try {
            $perPage = $request->get('per_page', 20);
            $page = $request->get('page', 1);
            Paginator::currentPageResolver(function () use ($page) {
                return $page;
            });

            $query = Notification::forUser(auth('sanctum')->id())
                ->with('sender:id,username,person_code')
                ->orderBy(...$this->sortFor($request, ['created_at', 'sent_at', 'read_at', 'priority']));

            if ($request->filled('type')) {
                $query->byType($request->type);
            }

            if ($request->filled('category')) {
                $query->byCategory($request->category);
            }

            if ($request->filled('priority')) {
                $query->byPriority($request->priority);
            }

            if ($request->read_status === 'unread') {
                $query->unread();
            } elseif ($request->read_status === 'read') {
                $query->read();
            }

            $notifications = $query->paginate($perPage);

            Log::info('Notifications retrieved', [
                'user_id' => auth('sanctum')->id(),
                'count' => $notifications->total(),
                'timestamp' => now()->toIso8601String(),
            ]);

            return $this->successResponse(
                [
                    'notifications' => NotificationResource::collection($notifications),
                    'pagination' => [
                        'current_page' => $notifications->currentPage(),
                        'per_page' => $notifications->perPage(),
                        'total' => $notifications->total(),
                        'last_page' => $notifications->lastPage(),
                    ],
                ],
                'Notifications retrieved',
                200
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Get Notifications', [
                'user_id' => auth('sanctum')->id(),
            ]);
        }
    }

    /**
     * Get unread notifications
     *
     * Retrieves paginated list of unread notifications for the authenticated user.
     * Supports pagination and sorting.
     *
     * Pagination Parameters:
     * - page: Current page number (default: 1)
     * - per_page: Items per page (default: 20, max: 100)
     * - sort_by: Field to sort by (default: created_at)
     * - sort_order: asc or desc (default: desc)
     */
    public function getUnreadNotifications(Request $request): JsonResponse
    {
        try {
            $perPage = $request->get('per_page', 20);
            $page = $request->get('page', 1);
            Paginator::currentPageResolver(function () use ($page) {
                return $page;
            });

            $query = Notification::forUser(auth('sanctum')->id())
                ->with('sender:id,username,person_code')
                ->unread()
                ->orderBy(...$this->sortFor($request, ['created_at', 'sent_at', 'read_at', 'priority']));

            $notifications = $query->paginate($perPage);

            Log::info('Unread notifications retrieved', [
                'user_id' => auth('sanctum')->id(),
                'count' => $notifications->total(),
                'timestamp' => now()->toIso8601String(),
            ]);

            return $this->successResponse(
                [
                    'notifications' => NotificationResource::collection($notifications),
                    'pagination' => [
                        'current_page' => $notifications->currentPage(),
                        'per_page' => $notifications->perPage(),
                        'total' => $notifications->total(),
                        'last_page' => $notifications->lastPage(),
                    ],
                ],
                'Unread notifications retrieved',
                200
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Get Unread Notifications', [
                'user_id' => auth('sanctum')->id(),
            ]);
        }
    }

    /**
     * Get alerts
     *
     * Retrieves paginated list of alerts for the authenticated user.
     * Supports pagination and sorting.
     *
     * Pagination Parameters:
     * - page: Current page number (default: 1)
     * - per_page: Items per page (default: 20, max: 100)
     * - sort_by: Field to sort by (default: created_at)
     * - sort_order: asc or desc (default: desc)
     * - severity: Filter by severity (info/warning/critical)
     * - read_status: all/read/unread (default: all)
     */
    public function getAlerts(Request $request): JsonResponse
    {
        try {
            $perPage = $request->get('per_page', 20);
            $page = $request->get('page', 1);
            Paginator::currentPageResolver(function () use ($page) {
                return $page;
            });

            $query = Alert::forUser(auth('sanctum')->id())
                ->with('sender:id,username,person_code')
                ->orderBy(...$this->sortFor($request, ['created_at', 'read_at', 'severity']));

            if ($request->filled('severity')) {
                $query->bySeverity($request->severity);
            }

            if ($request->read_status === 'unread') {
                $query->unread();
            } elseif ($request->read_status === 'read') {
                $query->where('is_read', true);
            }

            $alerts = $query->paginate($perPage);

            Log::info('Alerts retrieved', [
                'user_id' => auth('sanctum')->id(),
                'count' => $alerts->total(),
                'timestamp' => now()->toIso8601String(),
            ]);

            return $this->successResponse(
                [
                    'alerts' => AlertResource::collection($alerts),
                    'pagination' => [
                        'current_page' => $alerts->currentPage(),
                        'per_page' => $alerts->perPage(),
                        'total' => $alerts->total(),
                        'last_page' => $alerts->lastPage(),
                    ],
                ],
                'Alerts retrieved',
                200
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Get Alerts', [
                'user_id' => auth('sanctum')->id(),
            ]);
        }
    }

    /**
     * Get conversation messages
     *
     * Retrieves paginated conversation messages between authenticated user and another user.
     * Supports pagination and sorting.
     */
    public function getConversationMessages(Request $request, int $userId): JsonResponse
    {
        try {
            $perPage = $request->get('per_page', 20);
            $page = $request->get('page', 1);
            Paginator::currentPageResolver(function () use ($page) {
                return $page;
            });

            $messages = Message::conversation(auth('sanctum')->id(), $userId)
                ->with(['sender:id,username,person_code,avatar', 'receiver:id,username,person_code'])
                ->orderBy('created_at', 'desc')
                ->paginate($perPage);

            Log::info('Conversation messages retrieved', [
                'user_id' => auth('sanctum')->id(),
                'other_user_id' => $userId,
                'count' => $messages->total(),
                'timestamp' => now()->toIso8601String(),
            ]);

            return $this->successResponse(
                [
                    'messages' => MessageResource::collection($messages),
                    'pagination' => [
                        'current_page' => $messages->currentPage(),
                        'per_page' => $messages->perPage(),
                        'total' => $messages->total(),
                        'last_page' => $messages->lastPage(),
                    ],
                ],
                'Conversation messages retrieved',
                200
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Get Conversation Messages', [
                'user_id' => auth('sanctum')->id(),
                'other_user_id' => $userId,
            ]);
        }
    }

    /**
     * Send message
     *
     * Sends a message to another user.
     * Supports text, image, document types.
     * Attachments are array of URLs.
     */
    public function sendMessage(Request $request, int $receiverId): JsonResponse
    {
        try {
            $validated = $request->validate([
                'message_text' => 'required_without:attachments|string|max:2000',
                'message_type' => 'required|string|in:text,image,document',
                'attachments' => 'array',
                'attachments.*' => 'string|url',
            ]);

            $receiver = User::findOrFail($receiverId);

            Log::info('Sending message', [
                'sender_id' => auth('sanctum')->id(),
                'receiver_id' => $receiverId,
                'type' => $validated['message_type'],
                'timestamp' => now()->toIso8601String(),
            ]);

            $message = $this->notificationService->sendMessage(
                auth('sanctum')->user(),
                $receiver,
                $validated['message_text'] ?? '',
                $validated['message_type'],
                $validated['attachments'] ?? []
            );

            $this->logAudit(
                'send',
                'Message',
                $validated,
                $message->id,
                'success'
            );

            return $this->successResponse(
                new MessageResource($message),
                'Message sent',
                201
            );
        } catch (ModelNotFoundException $e) {
            return $this->notFoundResponse('User', $receiverId);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Send Message', [
                'receiver_id' => $receiverId,
                'user_id' => auth('sanctum')->id(),
            ]);
        }
    }

    /**
     * Mark notification as read
     *
     * Marks a specific notification as read.
     */
    public function markNotificationAsRead(int $id): JsonResponse
    {
        try {
            $notification = Notification::findOrFail($id);

            if ($notification->user_id !== auth('sanctum')->id()) {
                Log::warning('Unauthorized notification read attempt', [
                    'notification_id' => $id,
                    'user_id' => auth('sanctum')->id(),
                    'owner_id' => $notification->user_id,
                    'timestamp' => now()->toIso8601String(),
                ]);

                return $this->forbiddenResponse('read', 'Notification');
            }

            Log::info('Marking notification as read', [
                'notification_id' => $id,
                'user_id' => auth('sanctum')->id(),
                'timestamp' => now()->toIso8601String(),
            ]);

            $notification->markAsRead();

            $this->logAudit(
                'read',
                'Notification',
                ['notification_id' => $id],
                $id,
                'success'
            );

            return $this->successResponse(
                new NotificationResource($notification),
                'Notification marked as read',
                200
            );
        } catch (ModelNotFoundException $e) {
            return $this->notFoundResponse('Notification', $id);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Mark Notification As Read', [
                'notification_id' => $id,
                'user_id' => auth('sanctum')->id(),
            ]);
        }
    }

    /**
     * Mark all notifications as read
     *
     * Marks all unread notifications as read for the authenticated user.
     */
    public function markAllNotificationsAsRead(Request $request): JsonResponse
    {
        try {
            $user = auth('sanctum')->user();

            Log::info('Marking all notifications as read', [
                'user_id' => $user->id,
                'timestamp' => now()->toIso8601String(),
            ]);

            $count = $this->notificationService->markAllAsRead($user);

            $this->logAudit(
                'mark_all_read',
                'Notification',
                [],
                null,
                'success'
            );

            return $this->successResponse(
                ['count' => $count],
                'All notifications marked as read',
                200
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Mark All Notifications As Read', [
                'user_id' => auth('sanctum')->id(),
            ]);
        }
    }

    /**
     * Delete notification
     *
     * Deletes a specific notification.
     */
    public function deleteNotification(int $id): JsonResponse
    {
        try {
            $notification = Notification::findOrFail($id);

            if ($notification->user_id !== auth('sanctum')->id()) {
                Log::warning('Unauthorized notification delete attempt', [
                    'notification_id' => $id,
                    'user_id' => auth('sanctum')->id(),
                    'owner_id' => $notification->user_id,
                    'timestamp' => now()->toIso8601String(),
                ]);

                return $this->forbiddenResponse('delete', 'Notification');
            }

            Log::info('Deleting notification', [
                'notification_id' => $id,
                'user_id' => auth('sanctum')->id(),
                'timestamp' => now()->toIso8601String(),
            ]);

            $notification->delete();

            $this->logAudit(
                'delete',
                'Notification',
                [],
                $id,
                'success'
            );

            return $this->successResponse(
                null,
                'Notification deleted',
                200
            );
        } catch (ModelNotFoundException $e) {
            return $this->notFoundResponse('Notification', $id);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Delete Notification', [
                'notification_id' => $id,
                'user_id' => auth('sanctum')->id(),
            ]);
        }
    }

    /**
     * Mark alert as read
     *
     * Marks a specific alert as read.
     */
    public function markAlertAsRead(int $id): JsonResponse
    {
        try {
            $alert = Alert::findOrFail($id);

            if ($alert->user_id !== auth('sanctum')->id()) {
                Log::warning('Unauthorized alert read attempt', [
                    'alert_id' => $id,
                    'user_id' => auth('sanctum')->id(),
                    'owner_id' => $alert->user_id,
                    'timestamp' => now()->toIso8601String(),
                ]);

                return $this->forbiddenResponse('read', 'Alert');
            }

            Log::info('Marking alert as read', [
                'alert_id' => $id,
                'user_id' => auth('sanctum')->id(),
                'timestamp' => now()->toIso8601String(),
            ]);

            $alert->markAsRead();

            $this->logAudit(
                'read',
                'Alert',
                ['alert_id' => $id],
                $id,
                'success'
            );

            return $this->successResponse(
                new AlertResource($alert),
                'Alert marked as read',
                200
            );
        } catch (ModelNotFoundException $e) {
            return $this->notFoundResponse('Alert', $id);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Mark Alert As Read', [
                'alert_id' => $id,
                'user_id' => auth('sanctum')->id(),
            ]);
        }
    }

    /**
     * Mark message as read
     *
     * Marks a specific message as read.
     * Only receiver can mark as read.
     */
    public function markMessageAsRead(int $id): JsonResponse
    {
        try {
            $message = Message::findOrFail($id);

            if ($message->receiver_id !== auth('sanctum')->id()) {
                Log::warning('Unauthorized message read attempt', [
                    'message_id' => $id,
                    'user_id' => auth('sanctum')->id(),
                    'receiver_id' => $message->receiver_id,
                    'timestamp' => now()->toIso8601String(),
                ]);

                return $this->forbiddenResponse('read', 'Message');
            }

            Log::info('Marking message as read', [
                'message_id' => $id,
                'user_id' => auth('sanctum')->id(),
                'timestamp' => now()->toIso8601String(),
            ]);

            $message->markAsRead();

            $this->logAudit(
                'read',
                'Message',
                ['message_id' => $id],
                $message->id,
                'success'
            );

            return $this->successResponse(
                new MessageResource($message),
                'Message marked as read',
                200
            );
        } catch (ModelNotFoundException $e) {
            return $this->notFoundResponse('Message', $id);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Mark Message As Read', [
                'message_id' => $id,
                'user_id' => auth('sanctum')->id(),
            ]);
        }
    }
}
