{{--
    Breadcrumbs on every admin screen (DEC-287, owner 21-11). A page may pass Backpack's `$breadcrumbs` (label => link);
    otherwise the trail comes from the menu definition (App\Services\IAM\Menu\BreadcrumbService): Dashboard › the menu
    heads › the menu link › the page below it (New / Edit / View / its title). Heads are not pages, so they have no link.
    Shown at every width; never breaks a page (a failure just hides the trail).
--}}
@php
    $xlCrumbs = [];
    if (backpack_theme_config('breadcrumbs') && backpack_auth()->check()) {
        try {
            if (isset($breadcrumbs) && is_array($breadcrumbs) && $breadcrumbs !== []) {
                foreach ($breadcrumbs as $crumbLabel => $crumbLink) {
                    $xlCrumbs[] = ['label' => (string) $crumbLabel, 'url' => $crumbLink ?: null];
                }
            } else {
                $xlCrumbs = app(\App\Services\IAM\Menu\BreadcrumbService::class)
                    // the full path (with the app's sub-folder, e.g. /xlrm/public): the menu links' URLs carry it too
                    // the page's own @section('title') first — a view variable named $title may be sample data (UI kit)
                    ->trail(request()->getBaseUrl().request()->getPathInfo(), backpack_user(),
                        trim(strip_tags($__env->yieldContent('title'))) ?: (isset($title) && is_string($title) ? $title : null));
            }
        } catch (\Throwable $e) {
            report($e);
            $xlCrumbs = [];
        }
    }
@endphp
@if (count($xlCrumbs) > 1)
    <nav aria-label="{{ __('ui.breadcrumbs.label') }}" class="xl-breadcrumbs">
        <ol class="breadcrumb breadcrumb-arrows mb-2">
            @foreach ($xlCrumbs as $crumb)
                @if ($loop->last)
                    <li class="breadcrumb-item active" aria-current="page">{{ $crumb['label'] }}</li>
                @elseif ($crumb['url'])
                    <li class="breadcrumb-item"><a href="{{ $crumb['url'] }}">{{ $crumb['label'] }}</a></li>
                @else
                    <li class="breadcrumb-item text-body-secondary">{{ $crumb['label'] }}</li>
                @endif
            @endforeach
        </ol>
    </nav>
@endif
