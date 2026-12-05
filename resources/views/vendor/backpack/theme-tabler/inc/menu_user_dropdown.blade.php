{{-- DEC-067: Tabler-style user block — avatar (photo over initials), name and designation, and the account menu. --}}
@php
    $user = backpack_user();
    $avatarUrl = backpack_avatar_url($user);
    // DEC-102: one count everywhere — avatar = all, My communications = all, Inbox / Outbox = their totals, channels = theirs
    $xlCounts = app(\App\Services\Platform\Comms\MyCommunicationsService::class)->counts((int) $user->id);
    $xlBadge = fn (int $n) => $n > 99 ? '99+' : (string) $n;
@endphp

<div class="nav-item dropdown xl-user">
    {{-- BUG-270: `dropdown-toggle` — the theme's tabler.js highlights a sidebar link's parent through `a.dropdown-toggle`; without
         it the script threw on every page linked from this menu (My account …) and stopped before `window.bootstrap`. --}}
    <a href="#" class="nav-link dropdown-toggle d-flex lh-1 text-reset px-2" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-label="Open user menu{{ $xlCounts['total'] ? ' ('.$xlCounts['total'].' new)' : '' }}" aria-expanded="false">
        {{-- the unread count sits OUTSIDE the photo, bottom-left with a gap, so it never covers it (owner 05-10) --}}
        @if ($xlCounts['total'] > 0)
            <span class="badge bg-red text-white xl-avatar-count" title="{{ $xlCounts['total'] }} new">{{ $xlBadge($xlCounts['total']) }}</span>
        @endif
        <span class="avatar avatar-sm bg-primary-lt xl-avatar">
            {{ $user->avatar_initials ?? 'U' }}
            @if ($avatarUrl)
                <img src="{{ $avatarUrl }}" alt="" onerror="this.remove()">
            @endif
            @if (! ($xlCounts['total'] > 0))
                <span class="badge bg-success"></span>
            @endif
        </span>
        <div class="d-none d-xl-block ps-2 text-start">
            <div class="fw-medium">{{ $user->display_name ?? $user->username }}</div>
            <div class="mt-1 small text-secondary">{{ $user->primary_designation ?? 'Employee' }}</div>
        </div>
    </a>

    <div class="dropdown-menu dropdown-menu-end dropdown-menu-arrow xl-user-menu">
        <div class="dropdown-header d-flex align-items-center gap-2">
            <span class="avatar avatar-sm bg-primary-lt xl-avatar">
                {{ $user->avatar_initials ?? 'U' }}
                @if ($avatarUrl)
                    <img src="{{ $avatarUrl }}" alt="" onerror="this.remove()">
                @endif
            </span>
            <div class="text-truncate">
                <div class="fw-medium text-body text-truncate">{{ $user->display_name ?? $user->username }}</div>
                <div class="small text-secondary text-truncate">{{ $user->email ?: $user->username }}</div>
            </div>
        </div>
        <div class="dropdown-divider"></div>

        @if (Route::has('backpack.account.info'))
            <a href="{{ route('backpack.account.info') }}" class="dropdown-item">
                <i class="la la-user-circle dropdown-item-icon"></i> {{ trans('backpack::base.my_account') }}
            </a>
        @endif
        {{-- Personal items (owner 04-10, DEC-101 / DEC-102): everything about the user lives here and on the dashboard --}}
        @php
            $xlComms = \App\Services\Platform\Comms\MyCommunicationsService::CHANNELS;
        @endphp
        <a href="#xl-my-comms" class="dropdown-item d-flex align-items-center" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="xl-my-comms">
            <i class="la la-comments dropdown-item-icon"></i> My communications
            @if ($xlCounts['total'] > 0)<span class="badge bg-red text-white ms-auto">{{ $xlBadge($xlCounts['total']) }}</span>@endif
            <i class="la la-angle-down {{ $xlCounts['total'] > 0 ? 'ms-1' : 'ms-auto' }}" aria-hidden="true"></i>
        </a>
        <div class="collapse" id="xl-my-comms">
            @foreach (['inbox' => ['Inbox', 'la-inbox'], 'outbox' => ['Outbox', 'la-paper-plane']] as $xlBox => [$xlBoxLabel, $xlBoxIcon])
                <a href="{{ route('utils.mycomms.index', ['box' => $xlBox]) }}" class="dropdown-item ps-4 fw-medium d-flex align-items-center">
                    <i class="la {{ $xlBoxIcon }} dropdown-item-icon"></i> {{ $xlBoxLabel }}
                    @if ($xlCounts[$xlBox.'_total'] > 0)<span class="badge bg-red text-white ms-auto">{{ $xlBadge($xlCounts[$xlBox.'_total']) }}</span>@endif
                </a>
                @foreach ($xlComms[$xlBox] as $xlCode => $xlLabel)
                    <a href="{{ route('utils.mycomms.index', ['box' => $xlBox, 'channel' => $xlCode]) }}" class="dropdown-item ps-5 small text-secondary d-flex align-items-center">
                        {{ $xlLabel }}
                        @if (($xlCounts[$xlBox][$xlCode] ?? 0) > 0)<span class="badge bg-red-lt ms-auto">{{ $xlBadge($xlCounts[$xlBox][$xlCode]) }}</span>@endif
                    </a>
                @endforeach
            @endforeach
        </div>
        @if ($user->can('utl.docs.vw'))
            <a href="{{ route('utils.docs.index') }}" class="dropdown-item">
                <i class="la la-folder-open dropdown-item-icon"></i> {{ __('utils.docs.title') }}   {{-- DEC-224 #8: My Docs --}}
            </a>
        @endif
        @if ($user->can('utl.task.vw'))
            <a href="{{ route('utils.tasks.index') }}" class="dropdown-item">
                <i class="la la-tasks dropdown-item-icon"></i> My tasks
            </a>
        @endif
        {{-- one tickets entry: the ticket screen (its first box = tickets you raised, support requests included) for users
             with ticket access; everyone else gets My support tickets (raise + follow their own) --}}
        @if ($user->can('utl.tckt.vw'))
            <a href="{{ route('utils.tickets.index') }}" class="dropdown-item">
                <i class="la la-life-ring dropdown-item-icon"></i> My tickets
            </a>
        @elseif (Route::has('utils.support.mine'))
            <a href="{{ route('utils.support.mine') }}" class="dropdown-item">
                <i class="la la-life-ring dropdown-item-icon"></i> {{ __('utils.support.my_requests') }}
            </a>
        @endif
        @if ($user->can('utl.appr.vw'))
            <a href="{{ route('utils.approvals.index') }}" class="dropdown-item">
                <i class="la la-gavel dropdown-item-icon"></i> Approvals
            </a>
        @endif
        @if (setting('ui.appearance_enabled', true))   {{-- DEC-091 --}}
            <a href="#xl-theme-settings" class="dropdown-item" data-bs-toggle="offcanvas" role="button" aria-controls="xl-theme-settings">
                <i class="la la-palette dropdown-item-icon"></i> Appearance
            </a>
        @endif
        {{-- guides (owner 05-10): the user guide (Help centre) whenever its pages are installed (none in the WABA edition, DEC-355); developer guides + API docs in dev mode --}}
        @if (Route::has('utils.help.index') && is_dir(resource_path('help')))
            <a href="{{ route('utils.help.index') }}" class="dropdown-item">
                <i class="la la-book-reader dropdown-item-icon"></i> User guide
            </a>
        @endif
        @if (config('platform.dev_docs') && Route::has('laradocs.index'))
            <a href="{{ route('laradocs.index') }}" class="dropdown-item" target="_blank" rel="noopener">
                <i class="la la-book dropdown-item-icon"></i> Developer guides <span class="badge bg-azure-lt ms-auto">dev</span>
            </a>
        @endif
        @if (config('platform.dev_docs') && Route::has('l5-swagger.default.api') && ($user->can('sys.apid.vw') || app()->environment('local')))
            <a href="{{ route('l5-swagger.default.api') }}" class="dropdown-item" target="_blank" rel="noopener">
                <i class="la la-plug dropdown-item-icon"></i> API docs <span class="badge bg-azure-lt ms-auto">dev</span>
            </a>
        @endif
        @if (config('platform.dev_ui_kit'))
            <a href="{{ route('dev.ui.show') }}" class="dropdown-item">
                <i class="la la-swatchbook dropdown-item-icon"></i> UI kit <span class="badge bg-azure-lt ms-auto">dev</span>
            </a>
        @endif

        <div class="dropdown-divider"></div>
        @include('admin.partials.login-as-menu')   {{-- DEC-117: "Login as…" / "Return to my account" --}}
        @if (setting('security.screen_lock_enabled', true))
            <a href="{{ route('admin.session.lock-screen') }}" class="dropdown-item" data-xl-lock>
                <i class="la la-lock dropdown-item-icon"></i> Lock screen
            </a>
        @endif
        <a href="{{ backpack_url('logout') }}" class="dropdown-item text-danger">
            <i class="la la-sign-out-alt dropdown-item-icon"></i> {{ trans('backpack::base.logout') }}
        </a>
    </div>
</div>
