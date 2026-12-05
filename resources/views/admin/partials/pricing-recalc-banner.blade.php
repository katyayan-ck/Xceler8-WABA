{{--
    DEC-227 #7: master changes no longer recalculate prices on their own. While changes wait, pricing admins see this
    notice on every page with a link to Admin → Pricing → Recalculate. Never breaks the page (cache / database down).
    DEC-257 (owner 14-11): also while changes made outside a run wait (old → new on the Recalculate page) or an open
    Pricing Run has applied steps that are not calculated yet; a Recalculate button for those who may run it.
--}}
@php
    $xlRecalcUser = backpack_user();
    $xlRecalc = $xlRecalcUser && $xlRecalcUser->can('prc.rclc.vw')
        ? rescue(function () {
            $run = app(\App\Services\Vehicle\Pricing\Session\PricingSessionService::class)->gate();
            $applied = $run !== null && $run->published_at === null
                && collect((array) data_get($run->stats, 'run.steps', []))->contains(fn ($s) => ($s['state'] ?? null) === 'done');

            return [
                'marks' => app(\App\Services\Vehicle\Pricing\Engine\PricingRecalcService::class)->hasPending(),
                'changes' => app(\App\Services\Vehicle\Pricing\Session\PendingChangeService::class)->count(),
                'run' => $applied ? $run->id : null,
            ];
        }, null, false)
        : null;
@endphp
@if ($xlRecalc && ($xlRecalc['marks'] || $xlRecalc['changes'] > 0 || $xlRecalc['run']))
    <div class="alert alert-warning rounded-0 border-0 mb-0 py-1 small d-print-none" role="status">
        <div class="container-fluid d-flex flex-wrap align-items-center gap-2">
            <i class="la la-exclamation-triangle" aria-hidden="true"></i>
            @if ($xlRecalc['run'])
                <span>{{ __('pricing.recalc.banner_run', ['id' => $xlRecalc['run']]) }}</span>
                <a href="{{ route('pricing.workflow.run.index') }}" class="fw-medium">{{ __('pricing.run_ui.title') }}</a>
            @endif
            @if ($xlRecalc['marks'] || $xlRecalc['changes'] > 0)
                <span>{{ $xlRecalc['changes'] > 0 ? __('pricing.recalc.banner_pending', ['count' => $xlRecalc['changes']]) : __('pricing.recalc.banner') }}</span>
                @if ($xlRecalcUser->can('prc.wkfl.mg'))
                    <form method="POST" action="{{ route('pricing.recalculate') }}" class="d-inline"
                          onsubmit="return window.confirm(this.getAttribute('data-xl-confirm'))" data-xl-confirm="{{ __('pricing.recalc.banner_confirm') }}">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-warning py-0">{{ __('pricing.recalc.button') }}</button>
                    </form>
                @endif
                <a href="{{ route('pricing.recalculation-log') }}" class="fw-medium">{{ __('pricing.recalc.see_changes') }}</a>
            @endif
        </div>
    </div>
@endif
