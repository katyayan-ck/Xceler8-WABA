{{--
    Local machines only (BUG-244): this project's local setup keeps `php artisan config:cache`, so a pulled config change
    stays invisible until the cache is rebuilt (the AG Grid URL, then "Login As" silently not switching). Shows a notice
    when a config file is newer than the cache. Never on UAT / production (they rebuild the cache on every deploy).
--}}
@if (app()->environment('local') && app()->configurationIsCached())
    @php($xlStaleConfig = app(\App\Services\Platform\PreflightService::class)->configNewerThanCache())
    @if ($xlStaleConfig)
        <div class="alert alert-warning rounded-0 border-0 mb-0 py-1 small d-print-none" role="status">
            <div class="container-fluid">
                <i class="la la-exclamation-triangle me-1" aria-hidden="true"></i>
                Local config cache is out of date: <code>config/{{ $xlStaleConfig }}</code> changed after it was built — run
                <code>php artisan config:cache</code>.
            </div>
        </div>
    @endif
@endif
