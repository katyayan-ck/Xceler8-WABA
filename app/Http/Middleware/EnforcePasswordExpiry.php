<?php

namespace App\Http\Middleware;

use App\Services\IAM\MyAccountService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin requests: when the signed-in user's password is older than `account.password_expiry_days` (0 = off, the
 * default) — or an administrator set it and `account.force_change_after_admin_reset` is on (S5) — every screen sends
 * them to My Account to choose a new one (N4, DEC-095 #28). The account, session-lock and
 * sign-out routes stay open so the change can be made.
 */
class EnforcePasswordExpiry
{
    /** Routes that work while the password is expired. */
    private const OPEN = ['backpack.account.info', 'backpack.account.password', 'backpack.auth.logout', 'backpack.auth.login',
        'admin.session.lock-screen', 'admin.session.lock', 'admin.session.unlock', 'admin.session.activity'];

    /** Inject the services this middleware uses. */
    public function __construct(private readonly MyAccountService $account) {}

    /** Handle the request: send a user whose password has expired to My Account to change it. */
    public function handle(Request $request, Closure $next): Response
    {
        $user = backpack_user();
        // DEC-117: while "Login As" is active the user is someone else; their password is not the superadmin's to change
        if (! $user || $request->attributes->has('impersonation') || in_array((string) $request->route()?->getName(), self::OPEN, true) || ! $this->account->passwordExpired($user)) {
            return $next($request);
        }
        $message = $this->account->mustChangePassword($user) ? __('iam.flash.password_reset_must_change') : __('iam.flash.password_expired');

        return $request->expectsJson() || $request->ajax()
            ? response()->json(['message' => $message, 'code' => 'PASSWORD_EXPIRED'], 403)
            : redirect()->route('backpack.account.info')->with('warning', $message);
    }
}
