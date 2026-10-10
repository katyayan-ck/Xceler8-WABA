<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\BaseController;
use App\Services\AuthService;
use App\Services\Platform\Comms\ContactService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Authentication Controller
 *
 * Handles user authentication via OTP (One-Time Password)
 * - Request OTP: Send OTP to user's registered mobile and email
 * - Verify OTP: Validate OTP and issue authentication token
 * - Get Profile: Retrieve current authenticated user details
 * - Logout: Revoke authentication token
 *
 * Rate Limiting:
 * - OTP Request: Max 3 requests per 15 minutes per mobile
 * - OTP Verification: Max 5 attempts per 15 minutes per mobile
 * - Account Lock: 30 minutes after 5 failed verification attempts
 *
 * All timestamps returned in ISO 8601 format (2025-12-24T18:30:00Z)
 */
class AuthController extends BaseController
{
    protected AuthService $authService;

    /** Inject the services this controller uses. */
    public function __construct(AuthService $authService)
    {
        $this->authService = $authService;
    }

    /**
     * Request OTP
     *
     * Sends OTP to user's registered mobile and email.
     * Validates mobile format and checks if registered.
     * Rate limited to 3 requests per 15 minutes.
     */
    public function requestOtp(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'mobile' => 'required|string|min:10|max:10',
            ]);

            $result = $this->authService->requestOtp($validated['mobile'], $request);

            return $this->successResponse(
                $result['data'],
                $result['message'] ?? 'OTP sent successfully',
                200
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Request OTP', [
                'mobile' => app(ContactService::class)->mask((string) $request->input('mobile')),
                'ip_address' => $request->ip(),
            ]);
        }
    }

    /**
     * Verify OTP
     *
     * Validates OTP and issues authentication token.
     * Binds device session and enforces device limit (max 5).
     * Rate limited to 5 attempts per 15 minutes.
     */
    public function verifyOtp(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'mobile' => 'required|string|min:10|max:10',
                'otp' => 'required|string|min:6|max:6',
                'device_id' => 'required|string|max:255',
                'device_name' => 'required|string|max:255',
                'platform' => 'required|string|in:android,Android,ios,iOS,web,Web',
                'platform_version' => 'string|max:50',
                'fcm_token' => 'string|max:255',
            ]);

            $result = $this->authService->verifyOtp(
                $validated['mobile'],
                $validated['otp'],
                $validated['device_id'],
                $validated['device_name'],
                $validated['platform'],
                $request
            );

            return $this->successResponse(
                $result['data'],
                $result['message'] ?? 'OTP verified successfully',
                200
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Verify OTP', [
                'mobile' => app(ContactService::class)->mask((string) $request->input('mobile')),
                'ip_address' => $request->ip(),
            ]);
        }
    }

    /**
     * Get Profile
     *
     * Retrieves authenticated user details including roles and permissions.
     */
    public function me(Request $request): JsonResponse
    {
        try {
            $user = $request->user('sanctum');

            if (! $user) {
                return $this->unauthorizedResponse('No authenticated user found');
            }

            $result = $this->authService->getUserDetails($user);

            return $this->successResponse(
                $result['data'],
                $result['message'] ?? 'User profile retrieved successfully',
                200
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Get Profile', [
                'user_id' => auth('sanctum')->id(),
                'ip_address' => $request->ip(),
            ]);
        }
    }

    /**
     * Logout
     *
     * Revokes the current authentication token.
     */
    public function logout(Request $request): JsonResponse
    {
        try {
            $user = $request->user('sanctum');

            if (! $user) {
                return $this->unauthorizedResponse('No authenticated user found');
            }

            Log::info('User logout initiated', [
                'user_id' => $user->id,
                'ip_address' => $request->ip(),
                'timestamp' => now()->toIso8601String(),
            ]);

            $result = $this->authService->logout($user);

            Log::info('User logged out successfully', [
                'user_id' => $user->id,
                'timestamp' => now()->toIso8601String(),
            ]);

            $this->logAudit('logout', 'User', [], $user->id, 'success');

            return $this->successResponse(
                null,
                'Logged out successfully',
                200
            );
        } catch (Throwable $e) {
            return $this->handleException($e, 'Logout', [
                'user_id' => auth('sanctum')->id(),
                'ip_address' => $request->ip(),
            ]);
        }
    }
}
