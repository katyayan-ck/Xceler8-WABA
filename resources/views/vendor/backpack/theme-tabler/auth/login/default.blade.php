@extends(backpack_view('layouts.auth'))

@section('content')
<div class="page page-center">
    <div class="container container-tight py-4">
        <div class="text-center mb-4 display-6 auth-logo-container">
            <img src="{{ site_logo_url() }}" alt="{{ backpack_theme_config('project_name') }}" class="xl-site-logo xl-site-logo-lg" style="height:56px;width:auto;max-width:260px">
   {{-- DEC-083 --}}
            {{-- the dealership's full (legal) name under the logo, from Settings (owner 05-10) --}}
            @php $xlDealer = setting('dealership.legal_name') ?: setting('dealership.name'); @endphp
            @if ($xlDealer)
                <div class="xl-auth-dealer h3 mt-2 mb-0">{{ $xlDealer }}</div>
            @endif
        </div>
        @if (session('status'))
            <div class="alert alert-info" role="status">{{ session('status') }}</div>   {{-- e.g. the idle sign-out notice --}}
        @endif
        <div class="card card-md">
            <div class="card-body pt-0" {{-- style="background-color: burlywood" --}}>
                @include(backpack_view('auth.login.inc.form'))
            </div>
        </div>
        {{-- @if (config('backpack.base.registration_open'))
        <div class="text-center text-muted mt-4">
            <a tabindex="6" href="{{ route('backpack.auth.register') }}">{{ trans('backpack::base.register') }}</a>
        </div>
        @endif --}}
    </div>
</div>
@endsection
