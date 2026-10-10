@extends(backpack_view('blank'))

@section('title', $title)

{{-- Lite edition dashboard (DEC-120, owner 08-10): the signed-in user's details only. --}}
@section('content')
@php
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $avatarUrl = backpack_avatar_url($user);
@endphp
<div class="container-xl">
    <div class="row justify-content-center">
        <div class="col-12 col-md-10 col-lg-7">
            <div class="card mt-3" data-xl="off">
                <div class="card-body">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <span class="avatar avatar-lg bg-primary-lt xl-avatar">
                            {{ $user->avatar_initials ?? 'U' }}
                            @if ($avatarUrl)
                                <img src="{{ $avatarUrl }}" alt="" onerror="this.remove()">
                            @endif
                        </span>
                        <div class="min-w-0">
                            <div class="text-body-secondary small">{{ $greeting }}</div>
                            <h2 class="mb-0 text-truncate">{{ $user->display_name ?? $user->username }}</h2>
                            @if ($user->primary_designation)
                                <div class="text-body-secondary">{{ $user->primary_designation }}</div>
                            @endif
                        </div>
                    </div>
                    <dl class="row mb-0">
                        @foreach ($details as $label => $value)
                            <dt class="col-5 col-sm-4 text-body-secondary fw-normal">{{ $label }}</dt>
                            <dd class="col-7 col-sm-8 text-break">{{ $value }}</dd>
                        @endforeach
                    </dl>
                </div>
                <div class="card-footer d-flex justify-content-end">
                    <a href="{{ route('backpack.account.info') }}" class="btn btn-sm btn-outline-primary">
                        <i class="la la-user-circle me-1" aria-hidden="true"></i> My account
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
