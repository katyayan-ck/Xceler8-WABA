{{--
    DEC-319: the floating chat of the sales record pages (enquiry, OTF, quotation, booking) — mounted once by the admin
    layouts. A movable WhatsApp bubble opens / closes a movable window whose body (WhatsApp + Internal tabs) loads from
    sales.chat.panel when first opened. Nothing renders on other pages or for users who may not open the record's chat
    (App\Services\Sales\Chat\RecordChatService::mount()). Driven by public/js/xl-record-chat.js.
--}}
@php
    $xlRecordChat = backpack_auth()->check()
        ? app(\App\Services\Sales\Chat\RecordChatService::class)->mount(backpack_user(), request()->route()?->getName(), request()->route()?->parameters() ?? [])
        : null;
@endphp
@if ($xlRecordChat)
    <link rel="stylesheet" href="{{ asset('css/waba.css') }}?v={{ @filemtime(public_path('css/waba.css')) }}">
    <div class="xl-rchat" data-xl-rchat data-url="{{ $xlRecordChat['url'] }}" data-key="{{ $xlRecordChat['type'] }}-{{ $xlRecordChat['id'] }}">
        <button type="button" class="xl-rchat-bubble" data-rchat-toggle aria-expanded="false" aria-label="WhatsApp and internal chat">
            <i class="la la-whatsapp" aria-hidden="true"></i>
            @if ($xlRecordChat['unread'] > 0)
                {{-- DEC-333: unread customer messages of this record's chat; cleared when the window opens --}}
                <span class="xl-rchat-badge" data-rchat-unread>{{ $xlRecordChat['unread'] > 99 ? '99+' : $xlRecordChat['unread'] }}<span class="visually-hidden"> unread WhatsApp messages</span></span>
            @endif
        </button>
        <div class="xl-rchat-window d-none" role="dialog" aria-label="Chat" data-rchat-window>
            <div class="xl-rchat-head" data-rchat-drag>
                <i class="la la-arrows-alt text-body-secondary" aria-hidden="true"></i>
                <strong class="flex-grow-1 text-truncate" data-rchat-title>Chat</strong>
                <button type="button" class="btn-close" data-rchat-close aria-label="Close"></button>
            </div>
            <div class="xl-rchat-body" data-rchat-body>
                <div class="m-auto small text-body-secondary">Loading…</div>
            </div>
        </div>
    </div>
    <script defer src="{{ asset('js/xl-record-chat.js') }}?v={{ @filemtime(public_path('js/xl-record-chat.js')) }}"></script>
@endif
