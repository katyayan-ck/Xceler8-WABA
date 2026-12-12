@extends(backpack_view('blank'))

@section('title', $title)

{{--
    WABA → Inbox: conversations on the left (search, account, unread; refreshed every 15 s), the open chat on the right
    (new messages and ticks every 5 s). Replies: free text while the 24-hour window is open (the customer wrote in the
    last 24 h), an approved template any time. "New chat" opens a conversation with any number (first message = template).
    Also: images / documents inside the window, templates with a media header (attach the file), the "Open enquiry" link
    of the chat (or "Unassigned" for review), and the internal notes of the number (CRM users only, never sent).
--}}
@section('content')
<div class="container-fluid">
    <x-ui.page-header :title="$title" pretitle="WhatsApp · Marketing">
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="collapse" data-bs-target="#wabaNewChat"><i class="la la-plus me-1"></i>New chat</button>
    </x-ui.page-header>
    @include('admin.waba._partials.errors')

    <div class="collapse {{ $errors->has('phone') ? 'show' : '' }}" id="wabaNewChat">
        <div class="card card-body mb-3">
            <form method="POST" action="{{ route('waba.inbox.start') }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-4">
                    <label class="form-label" for="xl-account_code">WhatsApp account</label>
                    <x-ui.select name="account_code" :options="$activeAccounts" :selected="array_key_first($activeAccounts)" required />
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="newPhone">Mobile number</label>
                    <input type="tel" class="form-control" id="newPhone" name="phone" value="{{ old('phone') }}" placeholder="98765 43210" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="newName">Name <span class="text-body-secondary">(optional)</span></label>
                    <input type="text" class="form-control" id="newName" name="name" maxlength="150" value="{{ old('name') }}">
                </div>
                <div class="col-md-2"><button type="submit" class="btn btn-primary w-100"><i class="la la-comment me-1"></i>Open chat</button></div>
            </form>
        </div>
    </div>

    <div class="card waba-inbox">
        <div class="row g-0 h-100">
            {{-- conversation list --}}
            <div class="col-md-4 col-xl-3 border-end waba-pane {{ $conversation ? 'd-none d-md-flex' : '' }}">
                <form method="GET" action="{{ route('waba.inbox.index') }}" class="p-2 border-bottom d-flex flex-wrap gap-2" id="wabaListFilter">
                    <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm flex-grow-1" placeholder="Search name or number…">
                    @if (count($accounts) > 1)
                        <x-ui.select name="account" :options="$accounts" :selected="request('account')" placeholder="All accounts" class="form-select-sm" />
                    @endif
                    {{-- DEC-333: tabs by the 24-hour reply window, with counts (refreshed with the list) --}}
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    @if (request('sort') === 'expiry')<input type="hidden" name="sort" value="expiry">@endif {{-- DEC-371: soonest closing first --}}
                    <div class="nav nav-pills nav-fill small w-100 gap-1 waba-tabs" role="tablist" aria-label="Conversations">
                        @foreach (['all' => 'All', 'open' => 'Reply window', 'closed' => 'Template only', 'unread' => 'Unread', 'replies' => 'Replies'] as $key => $label)
                            <button type="submit" name="tab" value="{{ $key }}" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                                class="nav-link py-1 px-2 {{ $tab === $key ? 'active' : '' }}"
                                @if ($key === 'open') data-xl-tip="The customer wrote in the last 24 hours: a free-text reply is allowed" @elseif ($key === 'closed') data-xl-tip="No customer message in the last 24 hours: only an approved template can be sent" @elseif ($key === 'replies') data-xl-tip="Chats not linked to an enquiry yet (general replies, direct messages): open an enquiry from the chat" @endif>
                                {{ $label }} <span class="badge {{ $key === 'unread' ? 'bg-green-lt' : 'bg-secondary-lt' }} ms-1" data-tab-count="{{ $key }}">{{ $tabCounts[$key] ?? 0 }}</span>
                            </button>
                        @endforeach
                    </div>
                </form>
                <div class="waba-conv-list" id="wabaConvList">
                    @include('admin.waba.inbox._list', ['conversations' => $conversations, 'activeCode' => $conversation?->code])
                </div>
            </div>

            {{-- open conversation --}}
            <div class="col-md-8 col-xl-9 waba-pane {{ $conversation ? '' : 'd-none d-md-flex' }}">
                @if ($conversation)
                    <div class="d-flex align-items-center gap-2 p-2 border-bottom">
                        <a href="{{ route('waba.inbox.index', request()->only('q', 'account', 'tab', 'sort')) }}" class="btn btn-sm btn-ghost-secondary d-md-none" aria-label="Back to the list"><i class="la la-arrow-left"></i></a>
                        <span class="avatar rounded-circle bg-green-lt">{{ $conversation->initials() }}</span>
                        <div class="flex-grow-1 min-w-0">
                            <div class="fw-semibold text-truncate">{{ $conversation->displayName() }}</div>
                            <div class="small text-body-secondary">+{{ $conversation->phone }} · {{ $conversation->account?->label() }}</div>
                        </div>
                        @if ($conversation->enquiryUrl())
                            <a href="{{ $conversation->enquiryUrl() }}" class="btn btn-sm btn-outline-primary text-nowrap" title="{{ $conversation->link_note }}"><i class="la la-external-link-alt me-1"></i>Open enquiry</a>
                        @elseif ($conversation->link_status === 'UNMATCHED' || $conversation->link_status === 'ERROR')
                            <span class="badge bg-warning-lt" title="{{ $conversation->link_note }}">Unassigned · review</span>
                        @endif
                        @if ($quickEnquiry)
                            <button type="button" class="btn btn-sm btn-outline-indigo text-nowrap" data-bs-toggle="modal" data-bs-target="#wabaQuickEnquiry"
                                    data-xl-tip="Open an enquiry for this number and link the chat to it"><i class="la la-plus-circle me-1"></i><span>Add enquiry</span></button>
                        @endif
                        <button type="button" class="btn btn-sm btn-outline-warning text-nowrap" data-bs-toggle="collapse" data-bs-target="#wabaInternal" aria-expanded="false"
                                data-xl-tip="Internal notes about this chat (team only, never sent to WhatsApp; no @mentions — use the Internal Chat of the record)"><i class="la la-comments me-1"></i><span>Internal notes</span></button>
                        <span id="wabaWindow">
                            @if ($conversation->windowOpen())
                                <span class="badge bg-green-lt" title="You can reply with free text until then">Reply window open until {{ site_datetime($conversation->windowEndsAt()) }}</span>
                            @else
                                <span class="badge bg-secondary-lt" title="WhatsApp only allows templates when the customer has not written in the last 24 hours">Template only</span>
                            @endif
                        </span>
                    </div>

                    @if ($quickEnquiry)
                        {{-- DEC-359 (1.129): quick enquiry for a chat without one; the number's existing enquiry wins (MOM 4) --}}
                        <div class="modal fade" id="wabaQuickEnquiry" tabindex="-1" aria-labelledby="wabaQuickEnquiryTitle" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <form method="POST" action="{{ route('waba.inbox.enquiry', $conversation->code) }}" class="modal-content">
                                    @csrf
                                    <div class="modal-header">
                                        <h5 class="modal-title" id="wabaQuickEnquiryTitle">Add enquiry · +{{ $conversation->phone }}</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <div class="modal-body d-grid gap-2">
                                        <div>
                                            <label class="form-label" for="wabaQeName">Customer name</label>
                                            <input type="text" name="name" id="wabaQeName" class="form-control form-control-sm" maxlength="100" required value="{{ old('name', $conversation->name) }}">
                                        </div>
                                        <div>
                                            <label class="form-label" for="wabaQeSegment">Segment</label>
                                            <x-ui.select name="segment_code" id="wabaQeSegment" :options="$quickEnquiry['segments']" :selected="old('segment_code')" placeholder="Not known yet" class="form-select-sm" />
                                        </div>
                                        <div>
                                            <label class="form-label" for="wabaQeConsultant">Consultant</label>
                                            <x-ui.select name="consultant" id="wabaQeConsultant" :options="$quickEnquiry['consultants']" :selected="old('consultant')" placeholder="Assign later" class="form-select-sm" />
                                        </div>
                                        <div>
                                            <label class="form-label" for="wabaQeRemarks">Remarks</label>
                                            <textarea name="remarks" id="wabaQeRemarks" class="form-control form-control-sm" rows="2" maxlength="500">{{ old('remarks') }}</textarea>
                                        </div>
                                        <div class="small text-body-secondary">If the number already has an enquiry, the chat is linked to it and no new one is opened.</div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal"><i class="la la-times"></i><span>Cancel</span></button>
                                        <button type="submit" class="btn btn-sm btn-outline-indigo"><i class="la la-plus-circle"></i><span>Open enquiry</span></button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    @endif

                    {{-- DEC-291: internal notes are the chat's platform Chat thread (entity WA_CHAT): remarks and files → Notify (no @mentions on a WhatsApp chat, DEC-363) --}}
                    <div class="collapse border-bottom p-2" id="wabaInternal">
                        <x-chat.thread :model="$conversation" title="Internal notes" />
                    </div>

                    <div class="waba-thread" id="wabaThread">
                        @if ($messages->count() >= $limit)
                            <div class="text-center small text-body-secondary">Showing the latest {{ $limit }} messages.</div>
                        @endif
                        @include('admin.waba.inbox._messages', ['messages' => $messages])
                        @if ($messages->isEmpty())
                            <div class="text-center text-body-secondary my-auto" id="wabaEmpty">No messages yet. Start with an approved template below.</div>
                        @endif
                    </div>

                    <div class="waba-composer">
                        @if ($conversation->windowOpen())
                            <form method="POST" action="{{ route('waba.inbox.reply', $conversation->code) }}" class="d-flex gap-2 align-items-end" id="wabaReply">
                                @csrf
                                <textarea name="text" rows="2" maxlength="4096" class="form-control @error('text') is-invalid @enderror" placeholder="Type a reply… (Enter to send, Shift+Enter for a new line)" required>{{ old('text') }}</textarea>
                                <button type="submit" class="btn btn-success" aria-label="Send"><i class="la la-paper-plane"></i></button>
                            </form>
                            @error('text')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                            <form method="POST" action="{{ route('waba.inbox.attach', $conversation->code) }}" enctype="multipart/form-data" class="d-flex gap-2 mt-2" id="wabaAttach">
                                @csrf
                                <x-ui.upload name="file" id="wabaAttachFile" accept=".jpg,.jpeg,.png,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt" :max-kb="102400" class="form-control-sm" required aria-label="Image or document" />
                                <input type="text" name="caption" class="form-control form-control-sm" maxlength="1024" placeholder="Caption (optional)">
                                <button type="submit" class="btn btn-sm btn-outline-success text-nowrap"><i class="la la-paperclip me-1"></i>Send file</button>
                            </form>
                            @error('file')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                        @endif
                        <details class="mt-2" {{ $conversation->windowOpen() ? '' : 'open' }}>
                            <summary class="small text-body-secondary">Send an approved template{{ $conversation->windowOpen() ? '' : ' (the 24-hour window is closed)' }}</summary>
                            @if ($templates === [])
                                <div class="small text-body-secondary mt-2">This account has no approved template. <a href="{{ route('waba.templates.index') }}">Templates</a></div>
                            @else
                                <form method="POST" action="{{ route('waba.inbox.template', $conversation->code) }}" class="mt-2" id="wabaTplSend" enctype="multipart/form-data">
                                    @csrf
                                    <div class="row g-2">
                                        <div class="col-md-5">
                                            <select name="template_code" id="wabaTplPick" class="form-select" required>
                                                @foreach ($templates as $t)
                                                    <option value="{{ $t['code'] }}" @selected(old('template_code') === $t['code'])>{{ $t['name'] }} · {{ $t['language'] }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-7 d-flex gap-2 align-items-start">
                                            <div class="flex-grow-1 small text-body-secondary waba-bubble-body" id="wabaTplText"></div>
                                            <button type="submit" class="btn btn-outline-success"><i class="la la-paper-plane me-1"></i>Send template</button>
                                        </div>
                                    </div>
                                    <div class="mt-1 d-none" id="wabaTplHeader">
                                        <label class="form-label small mb-0" for="wabaTplHeaderFile">Header <span class="js-tpl-header-type"></span> (sent with the template)</label>
                                        <x-ui.upload name="header_file" id="wabaTplHeaderFile" accept=".jpg,.jpeg,.png,.mp4,.3gp,.pdf" :max-kb="102400" class="form-control-sm" disabled />
                                    </div>
                                    <div class="row g-2 mt-1" id="wabaTplVars"></div>
                                    @error('template_code')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                                    @error('template_values')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                                    @error('header_file')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                                </form>
                            @endif
                        </details>
                    </div>
                @else
                    <div class="m-auto text-center text-body-secondary p-5">
                        <i class="la la-whatsapp fs-1 d-block mb-2"></i>Pick a conversation, or start a <strong>New chat</strong>.
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@include('admin.waba._partials.styles')

@push('after_scripts')
<script>
(function () {
    const listBox = document.getElementById('wabaConvList');
    const filter = document.getElementById('wabaListFilter');
    const activeCode = @json($conversation?->code);
    const listUrl = @json(route('waba.inbox.list'));
    const typing = () => document.activeElement && ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName) && filter.contains(document.activeElement);

    // conversation list: refresh every 15 s with the same filters
    setInterval(() => {
        if (document.hidden || typing()) return;
        const params = new URLSearchParams(new FormData(filter));
        params.set('active', activeCode || '');
        fetch(listUrl + '?' + params, { headers: { 'Accept': 'text/html' } }).then((r) => r.ok ? r.text() : null).then((html) => {
            if (html === null) return;
            listBox.innerHTML = html;
            // DEC-333: the tab badges come with the list
            try {
                const counts = JSON.parse(listBox.querySelector('[data-tab-counts]')?.dataset.tabCounts || '{}');
                Object.entries(counts).forEach(([tab, n]) => { const b = filter.querySelector('[data-tab-count="' + tab + '"]'); if (b) b.textContent = n; });
            } catch (e) { /* keep the old counts */ }
        });
    }, 15000);

    if (!activeCode) return;

    const thread = document.getElementById('wabaThread');
    const msgUrl = @json($conversation ? route('waba.inbox.messages', $conversation->code) : null);
    const windowOpen = @json($conversation?->windowOpen());
    const ticks = { SENT: 'la-check', DELIVERED: 'la-check-double', READ: 'la-check-double text-primary', FAILED: 'la-exclamation-circle text-danger' };
    const lastId = () => Math.max(0, ...[...thread.querySelectorAll('[data-msg-id]')].map((el) => Number(el.dataset.msgId)));
    const atBottom = () => thread.scrollHeight - thread.scrollTop - thread.clientHeight < 80;
    thread.scrollTop = thread.scrollHeight;

    // new messages and ticks every 5 s
    setInterval(() => {
        if (document.hidden) return;
        fetch(msgUrl + '?after=' + lastId(), { headers: { 'Accept': 'application/json' } })
            .then((r) => r.ok ? r.json() : null)
            .then((json) => {
                if (!json) return;
                if (json.html.trim()) {
                    const stick = atBottom();
                    document.getElementById('wabaEmpty')?.remove();
                    thread.insertAdjacentHTML('beforeend', json.html);
                    if (stick) thread.scrollTop = thread.scrollHeight;
                }
                Object.entries(json.statuses || {}).forEach(([id, status]) => {
                    const icon = thread.querySelector(`[data-msg-id="${id}"] [data-msg-status]`);
                    if (icon && icon.dataset.msgStatus !== status) {
                        icon.className = 'la ' + (ticks[status] || 'la-clock');
                        icon.dataset.msgStatus = status;
                        icon.title = status;
                    }
                });
                if (json.window_open !== windowOpen && !document.querySelector('#wabaReply textarea:focus')) window.location.reload();   // switch the composer
            })
            .catch(() => {});
    }, 5000);

    // Enter sends, Shift+Enter = new line
    const reply = document.getElementById('wabaReply');
    reply?.querySelector('textarea').addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); if (e.target.value.trim()) reply.requestSubmit(); }
    });
    reply?.addEventListener('submit', () => reply.querySelector('button').disabled = true);

    // template picker: show the text and one input per variable
    const templates = @json($templates);
    const pick = document.getElementById('wabaTplPick');
    const oldValues = @json(old('values', []));
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    function showTemplate() {
        const t = templates.find((x) => String(x.code) === String(pick.value));
        document.getElementById('wabaTplText').innerHTML = t ? esc(t.body).replace(/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/g, '<span class="waba-var">$&</span>') : '';
        // a media-header template needs its image / video / document: show the uploader only then
        const header = document.getElementById('wabaTplHeader');
        const isMedia = !!t && ['IMAGE', 'VIDEO', 'DOCUMENT'].includes(t.header_type);
        header.classList.toggle('d-none', !isMedia);
        header.querySelector('input').disabled = !isMedia;
        header.querySelector('input').required = isMedia;
        header.querySelector('.js-tpl-header-type').textContent = isMedia ? t.header_type.toLowerCase() : '';
        document.getElementById('wabaTplVars').innerHTML = (t ? t.variables : []).map((v) => {
            const key = v.key.replace('.', ':');
            return `<div class="col-md-4"><div class="input-group input-group-sm"><span class="input-group-text">${esc(v.label)}</span>`
                + `<input type="text" class="form-control" name="values[${esc(key)}]" maxlength="1000" required value="${esc(oldValues[key] ?? (v.key === 'body.1' ? @json($conversation?->name ?? '') : ''))}" placeholder="${esc(v.example || '')}"></div></div>`;
        }).join('');
    }
    if (pick) { pick.addEventListener('change', showTemplate); showTemplate(); }

})();
</script>
@endpush
