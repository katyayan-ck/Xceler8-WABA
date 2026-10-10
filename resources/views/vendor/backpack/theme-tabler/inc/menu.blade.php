{{-- Top menu items (ordered left) --}}
@if (backpack_auth()->check())
<ul class="nav navbar-nav d-md-down-none">
    @include(backpack_view('inc.topbar_left_content'))
</ul>
@endif

{{-- Top menu right items: the user block (DEC-067). Lite edition (DEC-120): no colour-mode switch, no Appearance panel --}}
<ul class="nav navbar-nav d-flex flex-row flex-shrink-0 align-items-center @if(backpack_theme_config('html_direction') == 'rtl') me-0 @endif">

    @if (backpack_auth()->guest())
    <li class="nav-item">
        <a class="nav-link" href="{{ route('backpack.auth.login') }}">{{ trans('backpack::base.login') }}</a>
    </li>
    @if (config('backpack.base.registration_open'))
    <li class="nav-item">
        <a class="nav-link" href="{{ route('backpack.auth.register') }}">{{ trans('backpack::base.register') }}</a>
    </li>
    @endif
    @else

    @include(backpack_view('inc.topbar_right_content'))

    @include(backpack_view('inc.menu_user_dropdown'))
    @endif
</ul>
