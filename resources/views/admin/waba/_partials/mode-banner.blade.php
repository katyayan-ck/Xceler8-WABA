{{-- WABA module: the sending mode (WABA_MODE in .env). Testing = every message goes to WABA_TEST_NUMBER only. --}}
@php
    $wabaBlocked = \App\Services\Platform\Comms\Drivers\WhatsApp\WhatsAppCloudDriver::blockedReason();
    $wabaTestNumber = \App\Services\Platform\Comms\Drivers\WhatsApp\WhatsAppCloudDriver::testNumber();
@endphp
@if ($wabaBlocked)
    <div class="alert alert-danger py-2" role="alert"><i class="la la-ban me-1"></i>{{ $wabaBlocked }}</div>
@elseif (\App\Services\Platform\Comms\Drivers\WhatsApp\WhatsAppCloudDriver::testing())
    <div class="alert alert-warning py-2" role="alert">
        <i class="la la-flask me-1"></i><strong>Testing mode</strong>: every WhatsApp message (campaigns, replies, templates, files) goes to the
        test number <strong>+{{ $wabaTestNumber }}</strong> only, never to customers. Set <code>WABA_MODE=live</code> in .env to send for real.
    </div>
@endif
