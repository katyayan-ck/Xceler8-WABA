<?php

namespace App\Http\Middleware;

use App\Services\IAM\WebSessionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin requests (to-do S9, DEC-107): ends this browser's session when it was signed out from My account → Security
 * (here or in another browser), otherwise records / refreshes it in the session register (`WebSessionService::touch`).
 */
class TrackWebSession
{
    /** Inject the services this middleware uses. */
    public function __construct(private readonly WebSessionService $sessions) {}

    /** Handle the request: sign out a browser that was signed out elsewhere, record the rest. */
    public function handle(Request $request, Closure $next): Response
    {
        $user = backpack_user();
        if (! $user || ! $request->hasSession()) {
            return $next($request);
        }

        if ($this->sessions->isSignedOut($request)) {
            backpack_auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $message = __('iam.flash.session_ended_elsewhere');

            return $request->expectsJson() || $request->ajax()
                ? response()->json(['message' => $message, 'code' => 'IAM_SESSION_ENDED'], 401)
                : redirect()->route('backpack.auth.login')->with('status', $message);
        }

        $this->sessions->touch($request, $user);

        return $next($request);
    }
}
