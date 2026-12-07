{{--
    DEC-319 / DEC-357: the floating chat of the sales record pages (enquiry, OTF, quotation, booking) — mounted once by
    the admin layouts. A movable WhatsApp bubble opens / closes a movable window laid out like WhatsApp (teal header with
    the customer's avatar, name, number and reply-window state); its body (Chat + Internal Chat tabs) loads from sales.chat.panel
    when first opened. The bubble's unread count refreshes while the window is closed (sales.chat.unread, to-do 1.127).
    Nothing renders on other pages or for users who may not open the record's chat
    (App\Services\Sales\Chat\RecordChatService::mount()). Driven by public/js/xl-record-chat.js.
--}}
@php
    $xlRecordChat = backpack_auth()->check()
        ? app(\App\Services\Sales\Chat\RecordChatService::class)->mount(backpack_user(), request()->route()?->getName(), request()->route()?->parameters() ?? [])
        : null;
@endphp
@if ($xlRecordChat)
    <link rel="stylesheet" href="{{ asset('css/waba.css') }}?v={{ @filemtime(public_path('css/waba.css')) }}">
    <div class="xl-rchat" data-xl-rchat data-url="{{ $xlRecordChat['url'] }}" data-unread-url="{{ $xlRecordChat['unread_url'] }}" data-seen-url="{{ $xlRecordChat['seen_url'] }}" data-key="{{ $xlRecordChat['type'] }}-{{ $xlRecordChat['id'] }}">
        <button type="button" class="xl-rchat-bubble" data-rchat-toggle aria-expanded="false" aria-label="WhatsApp and internal chat">
            <i class="la la-whatsapp" aria-hidden="true"></i>
            @if ($xlRecordChat['unread'] > 0)
                {{-- DEC-360: what this user has not seen (customer WhatsApp messages + colleagues' Internal Chat messages); '@' = mentioned; refreshed live (DEC-357) --}}
                <span @class(['xl-rchat-badge', 'xl-rchat-badge-mention' => $xlRecordChat['mentions'] > 0]) data-rchat-unread>{{ $xlRecordChat['mentions'] > 0 ? '@' : '' }}{{ $xlRecordChat['unread'] > 99 ? '99+' : $xlRecordChat['unread'] }}<span class="visually-hidden"> unseen messages{{ $xlRecordChat['mentions'] > 0 ? ', you are mentioned' : '' }}</span></span>
            @endif
        </button>
        <div class="xl-rchat-window d-none" role="dialog" aria-label="Chat" data-rchat-window>
            <div class="xl-rchat-head" data-rchat-drag>
                <span class="xl-rchat-avatar" data-rchat-avatar aria-hidden="true"><i class="la la-user"></i></span>
                <div class="xl-rchat-who">
                    <strong class="text-truncate" data-rchat-title>Chat</strong>
                    <span class="text-truncate" data-rchat-sub></span>
                </div>
                <button type="button" class="btn-close btn-close-white" data-rchat-close aria-label="Close"></button>
            </div>
            <div class="xl-rchat-body" data-rchat-body>
                <div class="m-auto small text-body-secondary">Loading…</div>
            </div>
        </div>
    </div>
    <script defer src="{{ asset('js/xl-record-chat.js') }}?v={{ @filemtime(public_path('js/xl-record-chat.js')) }}"></script>
@endif
