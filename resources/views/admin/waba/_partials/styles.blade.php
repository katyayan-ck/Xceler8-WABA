{{-- WABA module stylesheet (public/css/waba.css); include once per page. --}}
@push('after_styles')
    <link rel="stylesheet" href="{{ asset('css/waba.css') }}?v={{ @filemtime(public_path('css/waba.css')) }}">
@endpush
