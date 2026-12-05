<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\BaseController;
use App\Http\Resources\AlertResource;
use App\Http\Resources\MessageResource;
use App\Http\Resources\NotificationResource;
use App\Models\User;
use App\Models\Utilities\Noty\Alert;
use App\Models\Utilities\Noty\Message;
use App\Models\Utilities\Noty\Notification;
use App\Services\FirebaseService;
use App\Services\NotificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * @OA\Tag(
 *     name="Notifications",
 *     description="Notification and messaging endpoints for managing notifications, alerts, devices, and messages"
 * )
 */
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
     *
     * @OA\Post(
     *     path="/devices/register",
     *     operationId="registerDevice",
     *     tags={"Notifications"},
     *     summary="Register device for push notifications",
     *     description="Register FCM token for device",
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"device_id","device_name","platform","fcm_token"},
     *
     *             @OA\Property(property="device_id", type="string", description="Unique device identifier"),
     *             @OA\Property(property="device_name", type="string", description="Device model/name"),
     *             @OA\Property(property="platform", type="string", enum={"android","ios","web"}),
     *             @OA\Property(property="platform_version", type="string", description="OS version"),
     *             @OA\Property(property="fcm_token", type="string", description="FCM registration token"),
     *             @OA\Property(property="metadata", type="object", description="Additional device info")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Device registered",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="devices/register"),
     *             @OA\Property(property="method", type="string", example="post"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=201),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2003022, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="IAM.DEVICE.CREATE.CREATED"),
     *             @OA\Property(property="project_response_message", type="string", example="Device registered successfully"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="device_id", type="string")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=400, description="Invalid input"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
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
     *
     * @OA\Delete(
     *     path="/devices/{id}",
     *     operationId="unregisterDevice",
     *     tags={"Notifications"},
     *     summary="Unregister device",
     *     description="Remove device from notifications",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="Device ID",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Device unregistered",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="devices/{id}"),
     *             @OA\Property(property="method", type="string", example="delete"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2003041, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="IAM.DEVICE.DELETE.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Device unregistered successfully"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *         )
     *     ),
     *
     *     @OA\Response(response=404, description="Device not found"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function unregisterDevice(string $deviceId): JsonResponse
    {
        try {
            $device = $this->notificationService->removeDeviceOf((int) auth('sanctum')->id(), $deviceId);
            $this->logAudit('unregister', 'UserDeviceToken', [], $device->id, 'success');

            return $this->successResponse(null, 'Device unregistered', 200);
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
     *
     * @OA\Get(
     *     path="/devices",
     *     operationId="getUserDevices",
     *     tags={"Notifications"},
     *     summary="Get user devices",
     *     description="List registered devices",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Devices retrieved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="devices"),
     *             @OA\Property(property="method", type="string", example="get"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2003411, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="IAM.DEVICE.LIST.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Devices retrieved"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *             @OA\Property(property="data", type="array",
     *
     *                 @OA\Items(
     *                     type="object",
     *
     *                     @OA\Property(property="id", type="integer"),
     *                     @OA\Property(property="device_id", type="string"),
     *                     @OA\Property(property="device_name", type="string"),
     *                     @OA\Property(property="platform", type="string"),
     *                     @OA\Property(property="is_active", type="boolean"),
     *                     @OA\Property(property="last_used_at", type="string", format="date-time")
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function getUserDevices(Request $request): JsonResponse
    {
        try {
            return $this->successResponse($this->notificationService->devicesOf((int) auth('sanctum')->id()), 'User devices retrieved', 200);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Get User Devices', [
                'user_id' => auth('sanctum')->id(),
            ]);
        }
    }

    /**
     * Revoke (deactivate) every push-device token of the current user.
     * Route POST /devices/revoke-all existed without this method (DEC-020).
     *
     * @OA\Post(
     *     path="/devices/revoke-all",
     *     summary="Stop push notifications to every device of the user",
     *     tags={"Devices"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="All devices revoked",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="devices/revoke-all"),
     *             @OA\Property(property="method", type="string", example="post"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2003041, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="IAM.DEVICE.DELETE.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="All devices revoked"),
     *             @OA\Property(property="data", type="object", @OA\Property(property="revoked", type="integer", example=3)),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Not signed in / no live device session")
     * )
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
     *
     * @OA\Get(
     *     path="/notifications",
     *     operationId="getNotifications",
     *     tags={"Notifications"},
     *     summary="Get user notifications",
     *     description="Retrieve paginated notifications",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="page",
     *         in="query",
     *         description="Page number",
     *
     *         @OA\Schema(type="integer", default=1)
     *     ),
     *
     *     @OA\Parameter(
     *         name="per_page",
     *         in="query",
     *         description="Items per page",
     *
     *         @OA\Schema(type="integer", default=20, maximum=100)
     *     ),
     *
     *     @OA\Parameter(
     *         name="sort_by",
     *         in="query",
     *         description="Sort field",
     *
     *         @OA\Schema(type="string", default="created_at")
     *     ),
     *
     *     @OA\Parameter(
     *         name="sort_order",
     *         in="query",
     *         description="Sort order",
     *
     *         @OA\Schema(type="string", enum={"asc","desc"}, default="desc")
     *     ),
     *
     *     @OA\Parameter(
     *         name="type",
     *         in="query",
     *         description="Filter by type",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Parameter(
     *         name="category",
     *         in="query",
     *         description="Filter by category",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Parameter(
     *         name="priority",
     *         in="query",
     *         description="Filter by priority",
     *
     *         @OA\Schema(type="string", enum={"low","normal","high","critical"})
     *     ),
     *
     *     @OA\Parameter(
     *         name="read_status",
     *         in="query",
     *         description="Filter by read status",
     *
     *         @OA\Schema(type="string", enum={"all","read","unread"}, default="all")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Notifications retrieved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="notifications"),
     *             @OA\Property(property="method", type="string", example="get"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2202411, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.NOTY.LIST.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Notifications retrieved"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(
     *                     property="notifications",
     *                     type="array",
     *
     *                     @OA\Items(ref="#/components/schemas/NotificationResource")
     *                 ),
     *
     *                 @OA\Property(property="pagination", type="object",
     *                     @OA\Property(property="current_page", type="integer"),
     *                     @OA\Property(property="per_page", type="integer"),
     *                     @OA\Property(property="total", type="integer"),
     *                     @OA\Property(property="last_page", type="integer")
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function getNotifications(Request $request): JsonResponse
    {
        try {
            $page = $this->notificationService->notificationsFor((int) auth('sanctum')->id(), $request->query());

            return $this->successResponse([
                'notifications' => NotificationResource::collection($page),
                'pagination' => [
                    'current_page' => $page->currentPage(),
                    'per_page' => $page->perPage(),
                    'total' => $page->total(),
                    'last_page' => $page->lastPage(),
                ],
            ], 'Notifications retrieved', 200);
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
     *
     * @OA\Get(
     *     path="/notifications/unread",
     *     operationId="getUnreadNotifications",
     *     tags={"Notifications"},
     *     summary="Get unread notifications",
     *     description="Retrieve paginated unread notifications",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="page",
     *         in="query",
     *         description="Page number",
     *
     *         @OA\Schema(type="integer", default=1)
     *     ),
     *
     *     @OA\Parameter(
     *         name="per_page",
     *         in="query",
     *         description="Items per page",
     *
     *         @OA\Schema(type="integer", default=20, maximum=100)
     *     ),
     *
     *     @OA\Parameter(
     *         name="sort_by",
     *         in="query",
     *         description="Sort field",
     *
     *         @OA\Schema(type="string", default="created_at")
     *     ),
     *
     *     @OA\Parameter(
     *         name="sort_order",
     *         in="query",
     *         description="Sort order",
     *
     *         @OA\Schema(type="string", enum={"asc","desc"}, default="desc")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Unread notifications retrieved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="notifications/unread"),
     *             @OA\Property(property="method", type="string", example="get"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2202411, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.NOTY.LIST.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Unread notifications retrieved"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(
     *                     property="notifications",
     *                     type="array",
     *
     *                     @OA\Items(ref="#/components/schemas/NotificationResource")
     *                 ),
     *
     *                 @OA\Property(property="pagination", type="object",
     *                     @OA\Property(property="current_page", type="integer"),
     *                     @OA\Property(property="per_page", type="integer"),
     *                     @OA\Property(property="total", type="integer"),
     *                     @OA\Property(property="last_page", type="integer")
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function getUnreadNotifications(Request $request): JsonResponse
    {
        try {
            $page = $this->notificationService->notificationsFor((int) auth('sanctum')->id(), $request->query(), true);

            return $this->successResponse([
                'notifications' => NotificationResource::collection($page),
                'pagination' => [
                    'current_page' => $page->currentPage(),
                    'per_page' => $page->perPage(),
                    'total' => $page->total(),
                    'last_page' => $page->lastPage(),
                ],
            ], 'Unread notifications retrieved', 200);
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
     *
     * @OA\Get(
     *     path="/alerts",
     *     operationId="getAlerts",
     *     tags={"Notifications"},
     *     summary="Get user alerts",
     *     description="Retrieve paginated alerts",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="page",
     *         in="query",
     *         description="Page number",
     *
     *         @OA\Schema(type="integer", default=1)
     *     ),
     *
     *     @OA\Parameter(
     *         name="per_page",
     *         in="query",
     *         description="Items per page",
     *
     *         @OA\Schema(type="integer", default=20, maximum=100)
     *     ),
     *
     *     @OA\Parameter(
     *         name="sort_by",
     *         in="query",
     *         description="Sort field",
     *
     *         @OA\Schema(type="string", default="created_at")
     *     ),
     *
     *     @OA\Parameter(
     *         name="sort_order",
     *         in="query",
     *         description="Sort order",
     *
     *         @OA\Schema(type="string", enum={"asc","desc"}, default="desc")
     *     ),
     *
     *     @OA\Parameter(
     *         name="severity",
     *         in="query",
     *         description="Filter by severity",
     *
     *         @OA\Schema(type="string", enum={"info","warning","critical"})
     *     ),
     *
     *     @OA\Parameter(
     *         name="read_status",
     *         in="query",
     *         description="Filter by read status",
     *
     *         @OA\Schema(type="string", enum={"all","read","unread"}, default="all")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Alerts retrieved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="alerts"),
     *             @OA\Property(property="method", type="string", example="get"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2202411, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.NOTY.LIST.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Alerts retrieved"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(
     *                     property="alerts",
     *                     type="array",
     *
     *                     @OA\Items(ref="#/components/schemas/AlertResource")
     *                 ),
     *
     *                 @OA\Property(property="pagination", type="object",
     *                     @OA\Property(property="current_page", type="integer"),
     *                     @OA\Property(property="per_page", type="integer"),
     *                     @OA\Property(property="total", type="integer"),
     *                     @OA\Property(property="last_page", type="integer")
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function getAlerts(Request $request): JsonResponse
    {
        try {
            $page = $this->notificationService->alertsFor((int) auth('sanctum')->id(), $request->query());

            return $this->successResponse([
                'alerts' => AlertResource::collection($page),
                'pagination' => [
                    'current_page' => $page->currentPage(),
                    'per_page' => $page->perPage(),
                    'total' => $page->total(),
                    'last_page' => $page->lastPage(),
                ],
            ], 'Alerts retrieved', 200);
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
     *
     * @OA\Get(
     *     path="/messages/user/{user_id}",
     *     operationId="getConversationMessages",
     *     tags={"Notifications"},
     *     summary="Get conversation messages",
     *     description="Retrieve messages with specific user",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="user_id",
     *         in="path",
     *         required=true,
     *         description="Other user ID",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Parameter(
     *         name="page",
     *         in="query",
     *         description="Page number",
     *
     *         @OA\Schema(type="integer", default=1)
     *     ),
     *
     *     @OA\Parameter(
     *         name="per_page",
     *         in="query",
     *         description="Items per page",
     *
     *         @OA\Schema(type="integer", default=20, maximum=100)
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Conversation retrieved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="messages/user/{user_id}"),
     *             @OA\Property(property="method", type="string", example="get"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2202411, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.NOTY.LIST.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Conversation retrieved"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(
     *                     property="messages",
     *                     type="array",
     *
     *                     @OA\Items(ref="#/components/schemas/MessageResource")
     *                 ),
     *
     *                 @OA\Property(property="pagination", type="object",
     *                     @OA\Property(property="current_page", type="integer"),
     *                     @OA\Property(property="per_page", type="integer"),
     *                     @OA\Property(property="total", type="integer"),
     *                     @OA\Property(property="last_page", type="integer")
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function getConversationMessages(Request $request, int $userId): JsonResponse
    {
        try {
            $page = $this->notificationService->conversation((int) auth('sanctum')->id(), $userId, $request->query());

            return $this->successResponse([
                'messages' => MessageResource::collection($page),
                'pagination' => [
                    'current_page' => $page->currentPage(),
                    'per_page' => $page->perPage(),
                    'total' => $page->total(),
                    'last_page' => $page->lastPage(),
                ],
            ], 'Conversation messages retrieved', 200);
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
     *
     * @OA\Post(
     *     path="/messages/user/{user_id}",
     *     operationId="sendMessage",
     *     tags={"Notifications"},
     *     summary="Send message to user",
     *     description="Send text or attachment message",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="user_id",
     *         in="path",
     *         required=true,
     *         description="Receiver user ID",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"message_text"},
     *
     *             @OA\Property(property="message_text", type="string", maxLength=2000, example="Hello, how are you?"),
     *             @OA\Property(property="message_type", type="string", enum={"text","image","document"}, example="text"),
     *             @OA\Property(property="attachments", type="array", nullable=true, @OA\Items(type="string"), description="Array of attachment URLs")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Message sent",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="messages/user/{user_id}"),
     *             @OA\Property(property="method", type="string", example="post"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=201),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2202282, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.NOTY.SEND.CREATED"),
     *             @OA\Property(property="project_response_message", type="string", example="Message sent successfully"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *             @OA\Property(property="data", ref="#/components/schemas/MessageResource")
     *         )
     *     ),
     *
     *     @OA\Response(response=400, description="Invalid input"),
     *     @OA\Response(response=404, description="User not found"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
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
     *
     * @OA\Post(
     *     path="/notifications/{id}/read",
     *     operationId="markNotificationAsRead",
     *     tags={"Notifications"},
     *     summary="Mark notification as read",
     *     description="Update notification read status",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="Notification ID",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Notification marked as read",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="notifications/{id}/read"),
     *             @OA\Property(property="method", type="string", example="post"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2202031, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.NOTY.EDIT.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Notification marked as read"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *             @OA\Property(property="data", ref="#/components/schemas/NotificationResource")
     *         )
     *     ),
     *
     *     @OA\Response(response=404, description="Notification not found"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function markNotificationAsRead(int $id): JsonResponse
    {
        try {
            $notification = $this->notificationService->readNotification($id, (int) auth('sanctum')->id());
            $this->logAudit('read', 'Notification', ['notification_id' => $id], $id, 'success');

            return $this->successResponse(new NotificationResource($notification), 'Notification marked as read', 200);
        } catch (ModelNotFoundException $e) {
            return $this->notFoundResponse('Notification', $id);
        } catch (AuthorizationException $e) {
            return $this->forbiddenResponse('read', 'Notification');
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
     *
     * @OA\Post(
     *     path="/notifications/mark-all-read",
     *     operationId="markAllNotificationsAsRead",
     *     tags={"Notifications"},
     *     summary="Mark all notifications as read",
     *     description="Update all unread notifications to read",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="All notifications marked as read",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="notifications/mark-all-read"),
     *             @OA\Property(property="method", type="string", example="post"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2202031, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.NOTY.EDIT.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="All notifications marked as read"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(property="count", type="integer", example=5)
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function markAllNotificationsAsRead(Request $request): JsonResponse
    {
        try {
            $user = auth('sanctum')->user();

            Log::info('Marking all notifications as read', [
                'user_id' => $user?->getAuthIdentifier(),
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
     *
     * @OA\Delete(
     *     path="/notifications/{id}",
     *     operationId="deleteNotification",
     *     tags={"Notifications"},
     *     summary="Delete notification",
     *     description="Remove notification",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="Notification ID",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Notification deleted",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="notifications/{id}"),
     *             @OA\Property(property="method", type="string", example="delete"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2202041, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.NOTY.DELETE.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Notification deleted successfully"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *         )
     *     ),
     *
     *     @OA\Response(response=404, description="Notification not found"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function deleteNotification(int $id): JsonResponse
    {
        try {
            $this->notificationService->deleteOwnNotification($id, (int) auth('sanctum')->id());
            $this->logAudit('delete', 'Notification', [], $id, 'success');

            return $this->successResponse(null, 'Notification deleted', 200);
        } catch (ModelNotFoundException $e) {
            return $this->notFoundResponse('Notification', $id);
        } catch (AuthorizationException $e) {
            return $this->forbiddenResponse('delete', 'Notification');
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
     *
     * @OA\Post(
     *     path="/alerts/{id}/read",
     *     operationId="markAlertAsRead",
     *     tags={"Notifications"},
     *     summary="Mark alert as read",
     *     description="Update alert read status",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="Alert ID",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Alert marked as read",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="alerts/{id}/read"),
     *             @OA\Property(property="method", type="string", example="post"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2202031, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.NOTY.EDIT.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Alert marked as read"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *             @OA\Property(property="data", ref="#/components/schemas/AlertResource")
     *         )
     *     ),
     *
     *     @OA\Response(response=404, description="Alert not found"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function markAlertAsRead(int $id): JsonResponse
    {
        try {
            $alert = $this->notificationService->readAlert($id, (int) auth('sanctum')->id());
            $this->logAudit('read', 'Alert', ['alert_id' => $id], $id, 'success');

            return $this->successResponse(new AlertResource($alert), 'Alert marked as read', 200);
        } catch (ModelNotFoundException $e) {
            return $this->notFoundResponse('Alert', $id);
        } catch (AuthorizationException $e) {
            return $this->forbiddenResponse('read', 'Alert');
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
     *
     * @OA\Post(
     *     path="/messages/{id}/read",
     *     operationId="markMessageAsRead",
     *     tags={"Notifications"},
     *     summary="Mark message as read",
     *     description="Update message read status",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="Message ID",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Message marked as read",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="messages/{id}/read"),
     *             @OA\Property(property="method", type="string", example="post"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2202031, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.NOTY.EDIT.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Message marked as read"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *             @OA\Property(property="data", ref="#/components/schemas/MessageResource")
     *         )
     *     ),
     *
     *     @OA\Response(response=404, description="Message not found"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function markMessageAsRead(int $id): JsonResponse
    {
        try {
            $message = $this->notificationService->readMessage($id, (int) auth('sanctum')->id());
            $this->logAudit('read', 'Message', ['message_id' => $id], $message->id, 'success');

            return $this->successResponse(new MessageResource($message), 'Message marked as read', 200);
        } catch (ModelNotFoundException $e) {
            return $this->notFoundResponse('Message', $id);
        } catch (AuthorizationException $e) {
            return $this->forbiddenResponse('read', 'Message');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Mark Message As Read', [
                'message_id' => $id,
                'user_id' => auth('sanctum')->id(),
            ]);
        }
    }
}
