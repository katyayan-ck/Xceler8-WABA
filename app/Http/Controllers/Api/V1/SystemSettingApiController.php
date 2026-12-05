<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\BaseController;
use App\Services\Platform\Settings\SettingsService;
use App\Services\SystemSettingService;
use App\Support\ErrorRef;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * SystemSettingApiController
 *
 * Provides REST API endpoints for managing system settings and configuration.
 * Allows retrieval and management of application-wide settings organized by topics.
 *
 * Features:
 * - List all system settings organized by topic/category
 * - Retrieve settings by topic (e.g., site, dealership, pricing)
 * - Get individual setting by key
 * - Update settings (admin only)
 * - Export settings as JSON
 * - Import settings from JSON
 * - Comprehensive error handling with standard error codes
 *
 * @category API Controllers
 *
 * @author VDMS Development Team
 *
 * @version 2.0
 */
class SystemSettingApiController extends BaseController
{
    protected SystemSettingService $settingService;

    /** Inject the services this controller uses. */
    public function __construct(SystemSettingService $settingService)
    {
        // Auth is applied by the auth:sanctum route group; controller-level
        // middleware() no longer exists in Laravel 11+ (BUG-159).
        $this->settingService = $settingService;
    }

    /**
     * Get all system settings
     *
     * Retrieves all active system settings organized by topic/category.
     *
     * @OA\Get(
     *     path="/system-settings",
     *     operationId="getAllSystemSettings",
     *     tags={"System Settings"},
     *     summary="Get all system settings",
     *     description="Retrieve all settings grouped by topic",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Settings retrieved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="system-settings"),
     *             @OA\Property(property="method", type="string", example="get"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2201411, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.SETTINGS.LIST.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Settings retrieved successfully"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(property="site", type="object",
     *                     @OA\Property(property="name", type="string"),
     *                     @OA\Property(property="logo", type="string")
     *                 )
     *             ),
     *             @OA\Property(property="timestamp", type="string", format="date-time")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function index(): JsonResponse
    {
        try {
            $settings = $this->settingService->allByTopic();

            return $this->successResponse($settings, 'Settings retrieved successfully', 200);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Get All Settings', ['user_id' => Auth::id()]);
        }
    }

    /**
     * Get settings by topic
     *
     * Retrieves settings for a specific topic/category.
     *
     * @OA\Get(
     *     path="/system-settings/topic/{topic}",
     *     operationId="getSettingsByTopic",
     *     tags={"System Settings"},
     *     summary="Get settings by topic",
     *     description="Retrieve settings for specific topic",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="topic",
     *         in="path",
     *         required=true,
     *         description="Settings topic (e.g., site, dealership)",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Settings retrieved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="system-settings/topic/{topic}"),
     *             @OA\Property(property="method", type="string", example="get"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2201411, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.SETTINGS.LIST.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Settings for topic retrieved"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *             @OA\Property(property="data", type="object")
     *         )
     *     ),
     *
     *     @OA\Response(response=404, description="Topic not found"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function getByTopic(string $topic): JsonResponse
    {
        try {
            $settings = $this->settingService->topic($topic);
            if (empty($settings)) {
                return $this->notFoundResponse('Topic', $topic);
            }

            return $this->successResponse($settings, "Settings for topic '{$topic}' retrieved", 200);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Get Settings By Topic', ['topic' => $topic, 'user_id' => Auth::id()]);
        }
    }

    /**
     * Category shortcuts: routes category/{site,dealership,pricing} existed without
     * these methods (DEC-020).
     *
     * @OA\Get(
     *     path="/system-settings/category/site",
     *     summary="Settings of the site category",
     *     tags={"System Settings"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Settings retrieved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="system-settings/category/site"),
     *             @OA\Property(property="method", type="string", example="get"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2201411, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.SETTINGS.LIST.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Settings retrieved"),
     *             @OA\Property(property="data", type="object"),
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
    public function siteSettings(): JsonResponse
    {
        return $this->categorySettings('site', fn () => $this->settingService->getSiteSettings());
    }

    /**
     * The `dealership` settings category (shortcut of topic listing).
     *
     * @OA\Get(
     *     path="/system-settings/category/dealership",
     *     summary="Settings of the dealership category",
     *     tags={"System Settings"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Settings retrieved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="system-settings/category/dealership"),
     *             @OA\Property(property="method", type="string", example="get"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2201411, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.SETTINGS.LIST.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Settings retrieved"),
     *             @OA\Property(property="data", type="object"),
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
    public function dealershipSettings(): JsonResponse
    {
        return $this->categorySettings('dealership', fn () => $this->settingService->getDealershipSettings());
    }

    /**
     * The `pricing` settings category (shortcut of topic listing).
     *
     * @OA\Get(
     *     path="/system-settings/category/pricing",
     *     summary="Settings of the pricing category",
     *     tags={"System Settings"},
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Settings retrieved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="system-settings/category/pricing"),
     *             @OA\Property(property="method", type="string", example="get"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2201411, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.SETTINGS.LIST.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Settings retrieved"),
     *             @OA\Property(property="data", type="object"),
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
    public function pricingSettings(): JsonResponse
    {
        return $this->categorySettings('pricing', fn () => $this->settingService->getPricingSettings());
    }

    private function categorySettings(string $category, \Closure $resolve): JsonResponse
    {
        try {
            return $this->successResponse($resolve(), "Settings for '{$category}' retrieved", 200);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Get Category Settings', ['category' => $category, 'user_id' => Auth::id()]);
        }
    }

    /**
     * Get single setting
     *
     * Retrieves a single setting by key.
     *
     * @OA\Get(
     *     path="/system-settings/{key}",
     *     operationId="getSetting",
     *     tags={"System Settings"},
     *     summary="Get single setting",
     *     description="Retrieve setting by key",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="key",
     *         in="path",
     *         required=true,
     *         description="Setting key (e.g., site.name)",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Setting retrieved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="system-settings/{key}"),
     *             @OA\Property(property="method", type="string", example="get"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2201011, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.SETTINGS.VIEW.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Setting retrieved successfully"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="key", type="string"),
     *                 @OA\Property(property="value", type="string")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=404, description="Setting not found"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function show(string $key): JsonResponse
    {
        try {
            $setting = $this->settingService->getSetting($key);
            if (! $setting) {
                return $this->notFoundResponse('Setting', $key);
            }

            return $this->successResponse($setting, 'Setting retrieved successfully', 200);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Get Setting', ['key' => $key, 'user_id' => Auth::id()]);
        }
    }

    /**
     * Update setting
     *
     * Updates a single setting value.
     * Requires admin permission.
     *
     * @OA\Put(
     *     path="/system-settings/{key}",
     *     operationId="updateSetting",
     *     tags={"System Settings"},
     *     summary="Update setting",
     *     description="Update setting value",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="key",
     *         in="path",
     *         required=true,
     *         description="Setting key",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"value"},
     *
     *             @OA\Property(property="value", type="string", example="new value")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Setting updated",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="system-settings/{key}"),
     *             @OA\Property(property="method", type="string", example="put"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2201031, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.SETTINGS.EDIT.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Setting updated successfully"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *             @OA\Property(property="data", type="object")
     *         )
     *     ),
     *
     *     @OA\Response(response=400, description="Invalid input"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Setting not found"),
     *     @OA\Response(response=500, description="Internal server error")
     *     )
     */
    public function update(Request $request, string $key): JsonResponse
    {
        try {
            $validated = $request->validate([
                'value' => 'required',
            ]);

            $setting = $this->settingService->getSetting($key);
            if (! $setting) {
                return $this->notFoundResponse('Setting', $key);
            }

            $this->authorize('utl.settings.mg');   // BUG-209: a permission check that can pass (the route checks it too)

            // DEC-091 / DEC-095 #5: SettingsService is the only writer (typing, encryption, audit, cache)
            $written = app(SettingsService::class)->set($key, $validated['value'], null, null, Auth::id());
            if (! $written->ok) {
                return $this->errorResponse($written->message, $written->code, 422);
            }
            $updated = $this->settingService->getSetting($key);

            $this->logAudit('update', 'SystemSetting', ['old' => $setting->value, 'new' => $validated['value']], $setting->id, 'success');

            return $this->successResponse($updated, 'Setting updated successfully', 200);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Update Setting', ['key' => $key, 'user_id' => Auth::id()]);
        }
    }

    /**
     * Export settings
     *
     * Exports all settings as JSON.
     *
     * @OA\Get(
     *     path="/system-settings/export/json",
     *     operationId="exportSettings",
     *     tags={"System Settings"},
     *     summary="Export all settings",
     *     description="Export settings as JSON",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Settings exported",
     *
     *         @OA\JsonContent(type="object")
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function exportSettings(): JsonResponse
    {
        try {
            $settings = $this->settingService->all();

            return $this->successResponse($settings, 'Settings exported successfully', 200);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Export Settings', ['user_id' => Auth::id()]);
        }
    }

    /**
     * Import settings
     *
     * Imports settings from JSON array.
     * Requires admin permission.
     *
     * @OA\Post(
     *     path="/system-settings/import/json",
     *     operationId="importSettings",
     *     tags={"System Settings"},
     *     summary="Import settings",
     *     description="Import settings from JSON",
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(type="array", @OA\Items(type="object"))
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Import completed",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="imported", type="integer"),
     *             @OA\Property(property="failed", type="integer")
     *         )
     *     ),
     *
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function importSettings(Request $request): JsonResponse
    {
        try {
            $this->authorize('utl.settings.mg');   // BUG-209

            $settings = $request->json()->all();
            $imported = 0;
            $failed = 0;
            $errors = [];

            foreach ($settings as $setting) {
                try {
                    $written = app(SettingsService::class)->set((string) $setting['key'], $setting['value'], null, null, Auth::id());
                    if (! $written->ok) {
                        // a refused value: the service's own message is meant for the user
                        $failed++;
                        $errors[] = ['key' => $setting['key'] ?? 'unknown', 'error' => $written->message];

                        continue;
                    }
                    $imported++;
                } catch (Throwable $e) {
                    $failed++;
                    $errors[] = [
                        'key' => $setting['key'] ?? 'unknown',
                        'error' => ErrorRef::userMessage($e),   // DEC-106: never the raw exception text to the client
                    ];
                    Log::error('Failed to import setting', [
                        'key' => $setting['key'] ?? 'unknown',
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            Log::info('Settings import completed', [
                'imported' => $imported,
                'failed' => $failed,
                'user_id' => Auth::id(),
            ]);

            $this->logAudit(
                'import',
                'SystemSetting',
                ['imported' => $imported, 'failed' => $failed],
                null,
                $failed === 0 ? 'success' : 'partial'
            );

            return $this->successResponse(
                [
                    'imported' => $imported,
                    'failed' => $failed,
                    'errors' => ! empty($errors) ? $errors : null,
                ],
                'Import completed',
                200
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Import Settings', [
                'user_id' => Auth::id(),
            ]);
        }
    }
}
