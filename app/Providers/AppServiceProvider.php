<?php

namespace App\Providers;

use App\Events\Platform\SettingsChanged;
use App\Http\Controllers\Admin\Account\AdminLoginController;
use App\Http\Middleware\ApplyImpersonation;
use App\Http\Middleware\EnforceAccessRule;
use App\Models\Admin\Branch;
use App\Models\Admin\Department;
use App\Models\Admin\Designation;
use App\Models\Admin\Division;
use App\Models\Admin\Employee;
use App\Models\Admin\Location;
use App\Models\Admin\Person;
use App\Models\Admin\Vertical;
use App\Models\Core\FailedJob;
use App\Models\User;
use App\Models\Utilities\KeyValue\Keyvalue;
use App\Models\Utilities\KeyValue\KeywordMaster;
use App\Models\Utilities\Settings\SystemSetting;
use App\Models\Vehicle\Pricing\Pricing;
use App\Models\Vehicle\Segment;
use App\Models\Vehicle\SubSegment;
use App\Models\Vehicle\Variant;
use App\Models\Vehicle\VehicleModel;
use App\Services\AuthService;
use App\Services\DateFormatService;
use App\Services\EnquiryReferenceService;
use App\Services\FirebaseService;
use App\Services\HR\EmployeeJourneyService;
use App\Services\IAM\AccessMap;
use App\Services\IAM\DataScope\DataScopeManager;
use App\Services\IAM\DataScope\ScopeResolver;
use App\Services\IAM\ImpersonationService;
use App\Services\IAM\WebSessionService;
use App\Services\IdentifierService;
use App\Services\NotificationService;
use App\Services\Org\EmployeeMatcher;
use App\Services\OrgService;
use App\Services\OtpNotificationService;
use App\Services\Platform\Settings\SettingsService;
use App\Services\Sales\Booking\BookingCoreService;
use App\Services\Sales\Booking\BookingDeliveryService;
use App\Services\Sales\Booking\BookingDmsService;
use App\Services\Sales\Booking\BookingExchangeService;
use App\Services\Sales\Booking\BookingFinanceService;
use App\Services\Sales\Booking\BookingInsuranceService;
use App\Services\Sales\Booking\BookingKycService;
use App\Services\Sales\Booking\BookingOtfService;
use App\Services\Sales\Booking\BookingRefundService;
use App\Services\Sales\Booking\BookingRtoService;
use App\Services\Sales\Concern\ConcernKeywordService;
use App\Services\Sales\OemReports\OemLookups;
use App\Services\SystemSettingService;
use App\Services\Vehicle\Pricing\Engine\PricingParamObserver;
use App\Services\Vehicle\Pricing\Engine\PricingParamRegistry;
use App\Services\Vehicle\Pricing\Engine\PricingRecalcService;
use App\Services\Vehicle\Pricing\Prices\PriceGroups;
use App\Services\Vehicle\Pricing\PricingSyncStamp;
use App\Services\Vehicle\Pricing\Session\PendingChangeService;
use App\Services\Vehicle\Pricing\Session\PricingChangeObserver;
use App\Services\Vehicle\Pricing\Session\PricingChangeRecorder;
use App\Support\Audit\UserResolver;
use App\Support\Routing\AdminRoutes;
use App\Support\Translation\OverridingLoader;
use Backpack\CRUD\app\Http\Controllers\Auth\LoginController;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use OwenIt\Auditing\Models\Audit;

/**
 * Application wiring: service bindings, admin route files, pricing observers, queue hooks, the Gate before hook (superadmin + denials) and the S9 Logout listener.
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

        // DEC-265: one set of OEM report master matches per request / job (its cache spans the rows of a run)
        $this->app->scoped(OemLookups::class);
        // DEC-298: the concern keyword codes and employee matches, once per request / job
        $this->app->scoped(ConcernKeywordService::class);
        $this->app->scoped(EmployeeMatcher::class);

        // DEC-212: form-label overrides (Utilities → Form labels) on top of the language files
        $this->app->extend('translation.loader', fn (Loader $loader) => new OverridingLoader($loader));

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
        // DEC-257: one pending-change log per request / job (the changes made here are never stopped by its guard)
        $this->app->scoped(PendingChangeService::class);
        // DEC-073: one change recorder per request / job (the pricing session it records into)
        $this->app->scoped(PricingChangeRecorder::class);
        $this->app->singleton(EmployeeJourneyService::class);
        $this->app->singleton(IdentifierService::class);
        $this->app->singleton(EnquiryReferenceService::class);
        $this->app->singleton(SystemSettingService::class);
        $this->app->singleton(DateFormatService::class, function ($app) {
            return new DateFormatService($app->make(SystemSettingService::class));
        });

        $this->app->singleton(BookingKycService::class, function ($app) {
            return new BookingKycService($app->make(IdentifierService::class));
        });
        $this->app->singleton(BookingDmsService::class);
        $this->app->singleton(BookingInsuranceService::class);
        $this->app->singleton(BookingRtoService::class);
        $this->app->singleton(BookingDeliveryService::class);
        $this->app->singleton(BookingFinanceService::class);
        $this->app->singleton(BookingExchangeService::class);
        $this->app->singleton(BookingRefundService::class);
        $this->app->singleton(BookingOtfService::class);
        $this->app->singleton(BookingCoreService::class);
        $this->app->singleton(PricingSyncStamp::class);
        $this->app->singleton(PricingRecalcService::class);
        $this->app->singleton(AccessMap::class);   // DEC-179: one map (and one request grant) per request / process
        $this->app->scoped(PriceGroups::class);   // DEC-228: member → group map, per request / job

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

                // DEC-179: a request an access rule let in holds the route's default codes (its gate + its action's check)
                if ($this->app->make(AccessMap::class)->granted($ability)) {
                    return true;
                }

                if (method_exists($user, 'deniesPermission') && $user->deniesPermission($ability)) {
                    return false;
                }

                // DEC-226: the everyday rights of every signed-in user (My Docs, tasks, tickets, raising approvals)
                if (in_array($ability, (array) config('everyone_permissions', []), true)) {
                    return true;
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
        // DEC-207 F-11: OrgService caches its lists for an hour; any save / delete of a model they are built from makes
        // them stale at once (one version bump — every write path fires these events: screens, workbooks, imports)
        foreach ([Branch::class, Location::class, Department::class,
            Division::class, Vertical::class, Designation::class,
            Employee::class, Person::class, User::class,
            Segment::class, SubSegment::class, VehicleModel::class,
            Variant::class, Keyvalue::class,
            KeywordMaster::class] as $orgSource) {
            $orgSource::saved(fn () => OrgService::forgetCaches());
            $orgSource::deleted(fn () => OrgService::forgetCaches());
        }

        // BUG-242: `->links()` pagers use the Bootstrap 5 markup Tabler styles; Laravel's default is Tailwind, which this app
        // does not load (desktop users saw only « Previous / Next », with no page numbers or result count)
        Paginator::useBootstrapFive();

        // W19c (DEC-097): admin routes are one file per module / process under routes/backpack/{module}/
        foreach (AdminRoutes::files(base_path('routes/backpack')) as $file) {
            require $file;
        }
        // DEC-179: the access map overrides a route's code check when an active rule names it (after Backpack's auth);
        // phase 2 (18-10): the same on api/* routes, before their `permission:` middleware runs
        $this->app['router']->pushMiddlewareToGroup((string) config('backpack.base.middleware_key', 'admin'), EnforceAccessRule::class);
        $this->app['router']->pushMiddlewareToGroup('api', EnforceAccessRule::class);

        // DEC-355: the pricing hooks below are skipped in the WABA edition, which carries no pricing code
        $pricing = class_exists(PricingRecalcService::class);
        // DEC-073: a pricing session records every row it writes so Discard can undo exactly its own changes
        if ($pricing) {
            foreach (PricingChangeRecorder::MODELS as $model) {
                $model::observe(PricingChangeObserver::class);
            }

            // DEC-083: pricing parameters / vehicle masters / accessories → automatic recalculation + the app's sync stamp
            foreach (PricingParamRegistry::all() as $model) {
                $model::observe(PricingParamObserver::class);
            }
        }
        // S9 (DEC-107): a normal sign-out ends this browser's row in the session register (fired before the session is
        // invalidated, so its id is still the signed-in one)
        // DEC-257: a price-affecting setting (global value) is a pending change and marks every vehicle for the Recalculate
        Event::listen(SettingsChanged::class, function (SettingsChanged $e) use ($pricing): void {
            if ($pricing && $e->scopeType === null && PendingChangeService::pricesSetting($e->key) && json_encode($e->old) !== json_encode($e->new)) {
                $this->app->make(PendingChangeService::class)->recordSetting($e->key, $e->old, $e->new);
                $this->app->make(PricingRecalcService::class)->markAll('setting '.$e->key);
            }
        });
        Event::listen(Logout::class, fn () => $this->app->make(WebSessionService::class)->markSignedOut(request()));
        // BUG-244: "Login As" must not depend on a fresh config cache. A cache built before DEC-117 dropped the middleware
        // (the switch was recorded while nothing switched) and kept the old audit resolver (audits would name the target).
        // Register the middleware after every provider has booted (Backpack builds the admin group from config in its own
        // boot), and pin the resolver.
        $this->app->booted(fn () => ApplyImpersonation::register($this->app->make('router')));
        config(['audit.user.resolver' => UserResolver::class]);
        // DEC-117: signing out also ends a "Login As" switch (with its audit row)
        Event::listen(Logout::class, function (): void {
            $impersonation = $this->app->make(ImpersonationService::class);
            if ($impersonation->isActive()) {
                $impersonation->stop('logout');
            }
        });
        // DEC-117: every audit written while switched is tagged with the impersonated user (the actor is the superadmin)
        Audit::creating(function (Audit $audit): void {
            $target = $this->app->make(ImpersonationService::class)->targetUserId();
            if ($target !== null && $audit->getAttribute('tags') !== 'impersonation') {
                $audit->setAttribute('tags', trim($audit->getAttribute('tags').',impersonating:'.$target, ','));
            }
        });
        // DEC-114 (O5): `/up` also proves the database answers — a query that throws makes Laravel's health route
        // return 500, so an external uptime monitor sees a real outage (a scope-free table, no data returned)
        Event::listen(DiagnosingHealth::class, fn () => FailedJob::query()->exists());
        // W7: the settings singleton memoises rows per request; a long-lived worker starts every job with fresh values
        Queue::before(function () {
            $this->app->make(SettingsService::class)->flushMemo();
            OrgService::flushMemo();
            SystemSetting::flushMemo();
        });
        $this->app->terminating(fn () => OrgService::flushPending());   // F-11: one more bump after a burst of saves
        Queue::after(function () use ($pricing) {   // once per queued job (workers never "terminate")
            OrgService::flushPending();
            if ($pricing) {
                $this->app->make(PricingSyncStamp::class)->flush();
                $this->app->make(PricingRecalcService::class)->dispatchPending();
            }
        });

        // {{-- @sitedate($booking->booking_date) --}} - one source of truth for
        // frontend date display, per the project UI rules (site date format, labels).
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
