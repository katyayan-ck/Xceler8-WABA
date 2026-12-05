@props(['title', 'pretitle' => null, 'pretitleUrl' => null])
{{--
    The one standard page header (the project UI rules "Dense, standard form screens"; to-do 1.4) — the `xl-page-head` look the
    newer screens use (Settings, vehicle content, bulk users): a small upper-case eyebrow (module · list, optionally a link
    back), the title, and the actions on the right (the slot, an `xl-toolbar`).
    <x-ui.page-header title="Edit branch" pretitle="Organisation · Branches" :pretitle-url="route('org.branch.index')">
        <a href="…" class="btn btn-sm btn-outline-secondary">Back</a>
    </x-ui.page-header>
--}}
<div {{ $attributes->merge(['class' => 'xl-page-head']) }}>
    <div>
        @if ($pretitle)
            <div class="text-body-secondary small text-uppercase fw-semibold">
                @if ($pretitleUrl)<a href="{{ $pretitleUrl }}" class="text-reset">{{ $pretitle }}</a>@else{{ $pretitle }}@endif
            </div>
        @endif
        <h2 class="mb-0 fw-bold">{{ $title }}</h2>
    </div>
    @if (trim((string) $slot) !== '')
        <div class="xl-toolbar">{{ $slot }}</div>
    @endif
</div>
