{{--
    DEC-319: body of the floating chat window (loaded into admin.partials.record-chat by xl-record-chat.js).
    $panel = RecordChatService::panel(): WhatsApp tab (the customer's conversation, reply / template / start) and Internal
    tab (the record's team chat). Forms carry data-rchat-form: the script posts them as JSON and reloads this body.
--}}
@php
    $wa = $panel['whatsapp'];
    $conv = $wa['conversation'];
    $textTemplates = array_values(array_filter($wa['templates'], fn ($t) => in_array(strtoupper((string) $t['header_type']), ['NONE', 'TEXT', ''], true)));
    $remarks = $panel['internal']['remarks'];
@endphp
<div class="xl-rchat-panel" data-rchat-panel data-title="{{ $panel['title'] }}{{ $panel['customer']['name'] ? ' · '.$panel['customer']['name'] : '' }}">
    <ul class="nav nav-tabs nav-fill xl-rchat-tabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button type="button" class="nav-link active" data-rchat-tab="whatsapp" role="tab" aria-selected="true"><i class="la la-whatsapp me-1 text-success" aria-hidden="true"></i>WhatsApp</button>
        </li>
        <li class="nav-item" role="presentation">
            <button type="button" class="nav-link" data-rchat-tab="internal" role="tab" aria-selected="false"><i class="la la-comments me-1 text-warning" aria-hidden="true"></i>Internal <span class="badge bg-secondary-lt ms-1">{{ count($remarks) }}</span></button>
        </li>
    </ul>

    {{-- WhatsApp --}}
    <div class="xl-rchat-pane" data-rchat-pane="whatsapp">
        <div class="d-flex flex-wrap align-items-center gap-2 px-2 py-1 border-bottom small">
            <span class="text-body-secondary">{{ $wa['phone'] ? '+'.$wa['phone'] : 'No mobile' }}</span>
            @if ($conv)
                <span class="text-body-secondary">· {{ $conv->account?->name }}</span>
                @if ($wa['window_open'])
                    <span class="badge bg-success-lt">24-hour window open</span>
                @else
                    <span class="badge bg-secondary-lt">Template only</span>
                @endif
                <a href="{{ route('waba.inbox.show', $conv->code) }}" class="btn btn-sm btn-outline-success ms-auto" target="_blank" rel="noopener"><i class="la la-external-link-alt"></i><span>Open in inbox</span></a>
            @endif
        </div>

        @if (! $wa['allowed'] || ($wa['reason'] && ! $conv))
            <div class="xl-empty m-auto p-3"><i class="la la-whatsapp"></i>{{ $wa['reason'] }}</div>
        @elseif (! $conv)
            <div class="m-auto p-3 text-center">
                <div class="small text-body-secondary mb-2">No WhatsApp chat with this customer yet. Start one; the first message must be an approved template.</div>
                <form method="POST" action="{{ route('waba.inbox.start') }}" data-rchat-form class="d-flex flex-wrap gap-2 justify-content-center">
                    @csrf
                    <input type="hidden" name="phone" value="{{ $wa['phone'] }}">
                    <input type="hidden" name="name" value="{{ $panel['customer']['name'] }}">
                    <label class="visually-hidden" for="xlRchatAccount">WhatsApp account</label>
                    <select name="account_code" id="xlRchatAccount" class="form-select form-select-sm w-auto" required>
                        @foreach ($wa['accounts'] as $code => $label)
                            <option value="{{ $code }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-sm btn-outline-success"><i class="la la-plus"></i><span>Start chat</span></button>
                </form>
            </div>
        @else
            <div class="waba-thread xl-rchat-thread" data-rchat-thread data-messages-url="{{ route('waba.inbox.messages', $conv->code) }}">
                @if ($wa['messages']->isEmpty())
                    <div class="text-center text-body-secondary small my-auto" data-rchat-empty>No messages yet. Start with an approved template below.</div>
                @endif
                @include('admin.waba.inbox._messages', ['messages' => $wa['messages']])
            </div>
            <div class="waba-composer xl-rchat-composer">
                @if ($wa['window_open'])
                    <form method="POST" action="{{ route('waba.inbox.reply', $conv->code) }}" data-rchat-form class="d-flex gap-2 align-items-end">
                        @csrf
                        <label class="visually-hidden" for="xlRchatReply">Reply</label>
                        <textarea name="text" id="xlRchatReply" rows="2" maxlength="4096" class="form-control form-control-sm" placeholder="Type a reply… (Enter to send)" required data-rchat-enter></textarea>
                        <button type="submit" class="btn btn-sm btn-success" aria-label="Send"><i class="la la-paper-plane"></i><span>Send</span></button>
                    </form>
                @endif
                <details class="mt-1" {{ $wa['window_open'] ? '' : 'open' }}>
                    <summary class="small text-body-secondary">Send an approved template{{ $wa['window_open'] ? '' : ' (the 24-hour window is closed)' }}</summary>
                    @if ($textTemplates === [])
                        <div class="small text-body-secondary mt-1">No approved text template on this account. Picture / document templates: <a href="{{ route('waba.inbox.show', $conv->code) }}" target="_blank" rel="noopener">Open in inbox</a>.</div>
                    @else
                        <form method="POST" action="{{ route('waba.inbox.template', $conv->code) }}" data-rchat-form data-rchat-templates="{{ json_encode($textTemplates) }}" class="mt-1">
                            @csrf
                            <div class="d-flex gap-2">
                                <label class="visually-hidden" for="xlRchatTpl">Template</label>
                                <select name="template_code" id="xlRchatTpl" class="form-select form-select-sm" required data-rchat-tpl>
                                    @foreach ($textTemplates as $t)
                                        <option value="{{ $t['code'] }}">{{ $t['name'] }} · {{ $t['language'] }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-sm btn-outline-success text-nowrap"><i class="la la-paper-plane"></i><span>Send template</span></button>
                            </div>
                            <div class="small text-body-secondary mt-1 waba-bubble-body" data-rchat-tpl-text></div>
                            <div class="row g-1 mt-1" data-rchat-tpl-vars></div>
                        </form>
                    @endif
                </details>
            </div>
        @endif
    </div>

    {{-- Internal (team chat; never sent to the customer) --}}
    <div class="xl-rchat-pane d-none" data-rchat-pane="internal">
        <div class="waba-notes xl-rchat-thread">
            @forelse ($remarks as $r)
                <div class="waba-note {{ (int) $r['actor_id'] === (int) backpack_user()->id ? 'waba-note-mine' : '' }}">
                    <div class="waba-note-head">
                        <strong>{{ $r['actor_name'] }}</strong>
                        <span class="text-body-secondary">{{ $r['time_iso'] ? site_datetime($r['time_iso']) : '' }}@if ($r['is_internal']) · <span class="badge bg-warning-lt">Internal</span>@endif</span>
                    </div>
                    <div class="text-wrap">{{ $r['removed'] ? 'Remark removed' : $r['body'] }}</div>
                </div>
            @empty
                <div class="text-center small text-body-secondary my-auto">Team notes about this record. Internal notes are seen by you, your managers and moderators; nothing here is sent to the customer. Type @username to notify a colleague.</div>
            @endforelse
        </div>
        @if ($panel['internal']['ref_type'])
            <form method="POST" action="{{ route('utils.chat.remark') }}" data-rchat-form class="p-2 border-top">
                @csrf
                <input type="hidden" name="ref_type" value="{{ $panel['internal']['ref_type'] }}">
                <input type="hidden" name="ref_id" value="{{ $panel['id'] }}">
                <div class="d-flex gap-2 align-items-end">
                    <label class="visually-hidden" for="xlRchatNote">Note</label>
                    <textarea name="body" id="xlRchatNote" rows="2" maxlength="5000" class="form-control form-control-sm" placeholder="Note… @username to mention" required data-rchat-enter></textarea>
                    <button type="submit" class="btn btn-sm btn-warning" aria-label="Save note"><i class="la la-paper-plane"></i><span>Save</span></button>
                </div>
                <div class="form-check form-check-inline mt-1 small">
                    <input type="hidden" name="internal" value="0">
                    <input class="form-check-input" type="checkbox" name="internal" value="1" id="xlRchatInternal" checked>
                    <label class="form-check-label" for="xlRchatInternal">Internal (you, your managers and moderators only)</label>
                </div>
            </form>
        @endif
    </div>
    <div class="text-danger small px-2" data-rchat-error></div>
</div>
