<?php

namespace App\Http\Middleware;

use App\Models\IAM\DeviceSession;
use App\Models\IAM\OtpAttemptLog;
use App\Support\ResponseCodes\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API (`validate_device`): the Sanctum token must carry a `device_id:<id>` ability that matches a live
 * `xlr8_iam_device_session` of the token's user; otherwise the request is refused in the project response format.
 */
class ValidateDevice
{
    /** Handle the request: refuse it unless the token is bound to a live device session of its user. */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('sanctum');

        if (! $user) {
            return ApiResponse::make($request, 'unauthenticated', null, 'Please sign in again.', [ApiResponse::issue('Please sign in again.', 'AUTH_UNAUTHORIZED')]);
        }

        $token = $user->currentAccessToken();

        if (! $token) {
            return ApiResponse::make($request, 'unauthenticated', null, 'Please sign in again.', [ApiResponse::issue('Please sign in again.', 'AUTH_UNAUTHORIZED')]);
        }

        $abilities = $token->abilities;
        $deviceId = null;

        foreach ($abilities as $ability) {
            if (strpos($ability, 'device_id:') === 0) {
                $deviceId = substr($ability, strlen('device_id:'));
                break;
            }
        }

        if (! $deviceId) {
            return ApiResponse::make($request, 'unauthenticated', null, 'This sign-in is not bound to a device. Please sign in again.', [ApiResponse::issue('This sign-in is not bound to a device. Please sign in again.', 'DEVICE_NOT_BOUND')]);
        }

        $deviceSession = DeviceSession::where('user_id', $user->id)
            ->where('device_id', $deviceId)
            ->whereNull('deleted_at')
            ->first();

        if (! $deviceSession) {
            OtpAttemptLog::create([
                'user_id' => $user->id,
                'mobile' => (string) ($user->primary_mobile ?? ''),
                'action' => 'locked',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'reason' => 'Invalid or revoked device',
                'created_by' => $user->id,
            ]);

            return ApiResponse::make($request, 'unauthenticated', null, 'This device was signed out or removed. Please sign in again.', [ApiResponse::issue('This device was signed out or removed. Please sign in again.', 'DEVICE_INVALID')]);
        }

        $deviceSession->update([
            'last_active_at' => now(),
            'updated_by' => $user->id,
        ]);

        $request->attributes->set('device_session', $deviceSession);

        return $next($request);
    }
}
