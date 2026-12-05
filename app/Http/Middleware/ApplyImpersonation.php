<?php

namespace App\Http\Middleware;

use App\Services\IAM\ImpersonationService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Login As" (DEC-117): while a superadmin has switched to another user, every admin request runs as that user — their
 * permissions, denials, menus and data scope. The login session itself stays the superadmin's (this runs after
 * AuthenticateSession / TrackWebSession). An expired or invalid switch ends here, back to the superadmin.
 * The target's own sensitive self-service actions (password, sessions / devices, profile) are blocked while switched.
 */
class ApplyImpersonation
{
    /** Routes that act on the signed-in person's own account — never "on behalf of" someone else. */
    private const BLOCKED = [
        'backpack.account.info.store', 'backpack.account.photo', 'backpack.account.personal', 'backpack.account.password',
        'admin.account.sessions.destroy', 'admin.account.sessions.destroy-others', 'admin.account.devices.destroy',
    ];

    /**
     * Make sure the admin middleware group runs this middleware (BUG-244). It is listed in
     * `config/backpack/base.php`, but a config cache built before that line existed silently dropped it: the switch
     * was recorded while nothing switched. `AppServiceProvider` calls this after boot. Laravel skips a middleware the
     * group already has, so with a fresh config this changes nothing.
     */
    public static function register(Router $router): void
    {
        $router->pushMiddlewareToGroup((string) config('backpack.base.middleware_key', 'admin'), self::class);
    }

    /** Inject the impersonation service. */
    public function __construct(private readonly ImpersonationService $impersonation) {}

    /** Swap in the target user for this request, or end an expired / invalid switch. */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->impersonation->isActive()) {
            return $next($request);
        }

        $ended = null;
        $current = $this->impersonation->current($ended);
        if ($current === null) {
            $message = match ($ended) {
                'expiry' => __('iam.impersonation.expired', ['minutes' => $this->impersonation->minutes()]),
                'setting' => __('iam.impersonation.ended_disabled'),
                default => __('iam.impersonation.ended_invalid'),
            };

            return $request->expectsJson()
                ? response()->json(['message' => $message, 'code' => 'IMPERSONATION_ENDED'], 409)
                : redirect(backpack_url('dashboard'))->with('warning', $message);
        }

        auth(backpack_guard_name())->setUser($current['target']);
        $request->attributes->set('impersonation', $current);

        if (in_array((string) $request->route()?->getName(), self::BLOCKED, true)) {
            return $request->expectsJson()
                ? response()->json(['message' => __('iam.impersonation.blocked'), 'code' => 'IMPERSONATION_BLOCKED'], 403)
                : back()->with('warning', __('iam.impersonation.blocked'));
        }

        return $next($request);
    }
}
