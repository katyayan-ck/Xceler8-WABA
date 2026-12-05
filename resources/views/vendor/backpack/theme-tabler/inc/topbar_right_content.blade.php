<li class="nav-item d-flex align-items-center me-1">
    {{-- F1 help (DEC-094, W16b) — same as pressing F1 --}}
    <a href="{{ route('utils.help.index') }}" class="nav-link px-2" data-xl-help-open title="{{ __('utils.help.title') }} (F1)" aria-label="{{ __('utils.help.title') }}">
        <i class="la la-question-circle fs-2" aria-hidden="true"></i>
    </a>
</li>
<li class="nav-item d-flex align-items-center me-1">
    {{-- DEC-192: clear this browser's cache for the site (login and appearance kept); handled by xl-ui.js --}}
    <button type="button" class="nav-link px-2 border-0 bg-transparent" data-xl-clear-cache="{{ route('admin.account.clear-cache') }}"
        data-xl-done="{{ __('ui.clear_cache.done') }}" data-xl-failed="{{ __('ui.clear_cache.failed') }}"
        title="{{ __('ui.clear_cache.label') }}" aria-label="{{ __('ui.clear_cache.label') }}">
        <i class="la la-broom fs-2" aria-hidden="true"></i>
    </button>
</li>
{{-- The notifications bell moved into the user menu (owner 04-10, DEC-102): counts on the avatar and My communications --}}
