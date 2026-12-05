{{-- WABA module: the sending-mode banner, then the form's validation errors as one alert (fields also show their own message). --}}
@include('admin.waba._partials.mode-banner')
@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        <div class="d-flex gap-2">
            <i class="la la-exclamation-circle fs-2"></i>
            <div>
                <h4 class="alert-title mb-1">Please correct the following</h4>
                <ul class="mb-0 ps-3">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
@endif
