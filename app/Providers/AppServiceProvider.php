<?php

namespace App\Providers;

use App\Http\Controllers\Admin\Account\AdminLoginController;
use App\Models\Core\FailedJob;
use App\Models\Utilities\Settings\SystemSetting;
use App\Services\AuthService;
use App\Services\DateFormatService;
use App\Services\EnquiryReferenceService;
use App\Services\FirebaseService;
use App\Services\HR\EmployeeJourneyService;
use App\Services\HR\HRJourneyService;
use App\Services\IAM\DataScope\DataScopeManager;
use App\Services\IAM\DataScope\ScopeResolver;
use App\Services\IAM\WebSessionService;
use App\Services\IdentifierService;
use App\Services\NotificationService;
use App\Services\OrgService;
use App\Services\OtpNotificationService;
use App\Services\Platform\Settings\SettingsService;
use App\Services\SystemSettingService;
use App\Support\Routing\AdminRoutes;
use Backpack\CRUD\app\Http\Controllers\Auth\LoginController;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

/**
 * Application wiring: service bindings, admin route files, queue hooks, the Gate before hook (superadmin + denials) and the S9 Logout listener.
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // N4 (DEC-095 #28): the admin login's lockout limits come from site settings
        $this->app->bind(LoginController::class, AdminLoginController::class);

        // // Register services as singletons for performance

        $this->app->bind(AuthService::class, function ($app) {
            return new AuthService(
                $app->make(Request::class),
                $app->make(CacheManager::class),
                $app->make(OtpNotificationService::class)
            );
        });

        // Firebase Services
        $this->app->singleton(FirebaseService::class, function ($app) {
            return new FirebaseService;
        });

        $this->app->singleton(NotificationService::class);

        // DEC-071: one scope resolver / manager per request (memoised scopes, opt-out state)
        $this->app->scoped(ScopeResolver::class);
        $this->app->scoped(DataScopeManager::class);
        $this->app->singleton(HRJourneyService::class);
        $this->app->singleton(EmployeeJourneyService::class);
        $this->app->singleton(IdentifierService::class);
        $this->app->singleton(EnquiryReferenceService::class);
        $this->app->singleton(SystemSettingService::class);
        $this->app->singleton(DateFormatService::class, function ($app) {
            return new DateFormatService($app->make(SystemSettingService::class));
        });

        // SuperAdmin wildcard bypass + user-level permission denial check — registered here in
        // register() (not boot()), and via afterResolving rather than the Gate facade, so this
        // callback attaches to the Gate BEFORE Spatie's own. Spatie's PermissionServiceProvider
        // registers its own Gate::before() inside ITS boot() (PermissionRegistrar::
        // registerPermissions()), which returns `true` immediately whenever the user has the
        // permission via role/direct grant — and Laravel's Gate stops at the FIRST non-null
        // "before" result. Registered in boot() (after all providers' register() phases), ours
        // would run SECOND and never get a chance to deny a permission the role already grants.
        // Since register() runs for every provider before boot() runs for any, resolving Gate's
        // afterResolving hook here guarantees ours attaches first — verified live: without this,
        // an explicit UserPermissionDenial had zero effect on a permission the user's role grants.
        $this->app->afterResolving(GateContract::class, function (GateContract $gate) {
            $gate->before(function ($user, string $ability) {
                if (! method_exists($user, 'isSuperAdmin')) {
                    return null;
                }

                if ($user->isSuperAdmin()) {
                    return true;
                }

                if (method_exists($user, 'deniesPermission') && $user->deniesPermission($ability)) {
                    return false;
                }

                return null;
            });
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot()
    {
        // BUG-242: `->links()` pagers use the Bootstrap 5 markup Tabler styles; Laravel's default is Tailwind, which this app
        // does not load (desktop users saw only « Previous / Next », with no page numbers or result count)
        Paginator::useBootstrapFive();

        // W19c (DEC-097): admin routes are one file per module / process under routes/backpack/{module}/
        foreach (AdminRoutes::files(base_path('routes/backpack')) as $file) {
            require $file;
        }

        // S9 (DEC-107): a normal sign-out ends this browser's row in the session register (fired before the session is
        // invalidated, so its id is still the signed-in one)
        Event::listen(Logout::class, fn () => $this->app->make(WebSessionService::class)->markSignedOut(request()));
        // DEC-114 (O5): `/up` also proves the database answers — a query that throws makes Laravel's health route
        // return 500, so an external uptime monitor sees a real outage (a scope-free table, no data returned)
        Event::listen(DiagnosingHealth::class, fn () => FailedJob::query()->exists());
        // W7: the settings singleton memoises rows per request; a long-lived worker starts every job with fresh values
        Queue::before(function () {
            $this->app->make(SettingsService::class)->flushMemo();
            OrgService::flushMemo();
            SystemSetting::flushMemo();
        });

        // {{-- @sitedate($booking->booking_date) --}} - one source of truth for
        // frontend date display.
        Blade::directive('sitedate', function ($expression) {
            return "<?php echo app(\App\Services\DateFormatService::class)->format({$expression}); ?>";
        });
        Blade::directive('sitedatetime', function ($expression) {
            return "<?php echo app(\App\Services\DateFormatService::class)->formatDateTime({$expression}); ?>";
        });

        // Backpack's own date / datetime columns follow the same site setting (DEC-066). Skipped when
        // the database is not reachable (package discovery, fresh installs).
        rescue(function () {
            $dates = $this->app->make(DateFormatService::class);
            config([
                'backpack.ui.default_date_format' => $dates->isoFormat(),
                'backpack.ui.default_datetime_format' => $dates->isoFormat(true),
            ]);
        }, null, false);
    }
}
