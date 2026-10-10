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
     */
    public function siteSettings(): JsonResponse
    {
        return $this->categorySettings('site', fn () => $this->settingService->getSiteSettings());
    }

    /**
     * The `dealership` settings category (shortcut of topic listing).
     */
    public function dealershipSettings(): JsonResponse
    {
        return $this->categorySettings('dealership', fn () => $this->settingService->getDealershipSettings());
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
