{{--
    DEC-319 / DEC-357: body of the floating chat window (loaded into admin.partials.record-chat by xl-record-chat.js),
    laid out like WhatsApp. $panel = RecordChatService::panel():
    - WhatsApp tab: the customer's conversation (bubbles, date chips, sender names) with the chat's internal notes between
      the messages (yellow); composer = template · attach · text · send. The "Internal note" switch — or a closed
      24-hour window — saves the text as an internal note on the WhatsApp chat (WA_CHAT), never sent to the customer.
      No @mentions here (DEC-363: WhatsApp / WABA has no group messaging). No chat yet → pick the account and the first
      template here (sales.chat.start).
    - Internal Chat tab (DEC-363, was "Team"): the record's internal group chat; @mentions notify (ChatService, CHAT-08).
    Forms carry data-rchat-form: the script posts them as JSON and reloads this body.
--}}
@php
    use App\Services\Sales\Chat\RecordChatService;

    $wa = $panel['whatsapp'];
    $conv = $wa['conversation'];
    $remarks = $panel['internal']['remarks'];
    $names = $panel['mention_names'];
    $me = (int) backpack_user()->id;
    $customer = $panel['customer']['name'] ?: ($conv?->displayName() ?? $panel['title']);
    $initials = collect(preg_split('/\s+/', trim((string) $customer)) ?: [])->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '#';
    $subtitle = collect([$wa['phone'] ? '+'.$wa['phone'] : null, $panel['title']])->filter()->implode(' · ');
    $windowText = ! $conv ? 'No WhatsApp chat yet' : ($wa['window_open'] ? 'Reply window open till '.site_datetime($conv->windowEndsAt()) : 'Window closed · template only');

    // the WhatsApp thread: messages and internal notes in time order (runs of messages rendered by the inbox partial)
    $items = collect($wa['messages'])->map(fn ($m) => ['t' => $m->created_at?->getTimestamp() ?? 0, 'msg' => $m])
        ->concat(collect($wa['notes'])->filter(fn ($n) => ! $n['removed'])->map(fn ($n) => ['t' => $n['time_iso'] ? strtotime($n['time_iso']) : 0, 'note' => $n]))
        ->sortBy('t')->values();
    $runs = [];
    foreach ($items as $item) {
        if (isset($item['msg'])) {
            if ($runs === [] || ! isset(end($runs)['msgs'])) {
                $runs[] = ['msgs' => collect()];
            }
            $runs[array_key_last($runs)]['msgs']->push($item['msg']);
        } else {
            $runs[] = ['note' => $item['note']];
        }
    }
    $tplJson = fn (array $list) => json_encode(array_map(fn ($t) => ['code' => $t['code'], 'name' => $t['name'], 'language' => $t['language'],
        'header_type' => strtoupper((string) ($t['header_type'] ?? '')), 'body' => $t['body'], 'variables' => $t['variables'], 'default' => ! empty($t['default'])], $list));
@endphp
<div class="xl-rchat-panel" data-rchat-panel
     data-title="{{ $customer }}" data-subtitle="{{ $subtitle }}" data-initials="{{ $initials }}" data-window="{{ $windowText }}"
     data-mentions="{{ json_encode($panel['mentionables']) }}">
    <div class="xl-rchat-tabs" role="tablist">
        <button type="button" class="xl-rchat-tab active" data-rchat-tab="whatsapp" role="tab" aria-selected="true"><i class="la la-whatsapp" aria-hidden="true"></i><span>Chat</span></button>
        <button type="button" class="xl-rchat-tab" data-rchat-tab="internal" role="tab" aria-selected="false"><i class="la la-users" aria-hidden="true"></i><span>Internal Chat</span>
            {{-- DEC-360: the Internal Chat messages this user has not seen yet --}}
            @if ($panel['unread']['team'] > 0)<span class="xl-rchat-tab-count" data-rchat-tab-unread>{{ $panel['unread']['mentions'] > 0 ? '@' : '' }}{{ $panel['unread']['team'] }}</span>@endif
        </button>
    </div>

    {{-- WhatsApp --}}
    <div class="xl-rchat-pane" data-rchat-pane="whatsapp">
        <div class="xl-rchat-wall xl-rchat-thread" data-rchat-thread @if ($conv) data-messages-url="{{ route('waba.inbox.messages', $conv->code) }}" @endif>
            <div class="xl-rchat-system"><i class="la la-lock" aria-hidden="true"></i> {{ $windowText }}. Internal notes are never sent to the customer.</div>

            @if (! $wa['allowed'] || ($wa['reason'] && ! $conv))
                <div class="xl-rchat-system">{{ $wa['reason'] }}</div>
            @elseif (! $conv)
                {{-- DEC-357 (1.126): start the chat here — account + first approved template (+ its file) --}}
                @php $firstAccount = array_key_first($wa['accounts']); @endphp
                <form method="POST" action="{{ route('sales.chat.start', [$panel['type'], $panel['id']]) }}" data-rchat-form
                      data-rchat-templates-by-account="{{ json_encode(collect($wa['start_templates'])->map(fn ($list) => json_decode($tplJson($list), true))) }}"
                      class="xl-rchat-card" enctype="multipart/form-data">
                    @csrf
                    <div class="fw-medium mb-1"><i class="la la-whatsapp text-success" aria-hidden="true"></i> Start a WhatsApp chat</div>
                    <div class="small text-body-secondary mb-2">The first message to a customer must be an approved template.</div>
                    <label class="form-label small mb-0" for="xlRchatAccount">WhatsApp number</label>
                    <select name="account_code" id="xlRchatAccount" class="form-select form-select-sm mb-2" required data-rchat-account>
                        @foreach ($wa['accounts'] as $code => $label)
                            <option value="{{ $code }}" @selected($code === $firstAccount)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @include('admin.sales.chat._template_fields', ['templates' => $wa['start_templates'][$firstAccount] ?? [], 'tplJson' => $tplJson, 'idPrefix' => 'xlRchatStart'])
                    <button type="submit" class="btn btn-sm btn-success w-100 mt-2"><i class="la la-paper-plane"></i><span>Send and start chat</span></button>
                </form>
            @else
                @if ($items->isEmpty())
                    <div class="xl-rchat-system" data-rchat-empty>No messages yet. Send an approved template to begin.</div>
                @endif
                @foreach ($runs as $run)
                    @if (isset($run['msgs']))
                        @include('admin.waba.inbox._messages', ['messages' => $run['msgs']])
                    @else
                        @php $n = $run['note']; @endphp
                        <div class="waba-msg {{ (int) $n['actor_id'] === $me ? 'waba-msg-out' : 'waba-msg-in' }} xl-rchat-note" data-day="{{ $n['time_iso'] ? substr($n['time_iso'], 0, 10) : '' }}">
                            <div class="waba-bubble">
                                <div class="waba-msg-sender"><i class="la la-sticky-note" aria-hidden="true"></i> Internal note · {{ $n['actor_name'] }}</div>
                                <div class="waba-bubble-body">{!! RecordChatService::mentionHtml($n['body'], []) !!}</div>
                                <div class="waba-msg-meta">{{ $n['time_iso'] ? \Illuminate\Support\Carbon::parse($n['time_iso'])->format('H:i') : '' }}</div>
                            </div>
                        </div>
                    @endif
                @endforeach
            @endif
        </div>

        @if ($conv)
            {{-- template sheet (opened by the template button): every approved template, with its file when it has a picture / document header --}}
            <form method="POST" action="{{ route('waba.inbox.template', $conv->code) }}" data-rchat-form data-rchat-sheet="template"
                  class="xl-rchat-sheet d-none" enctype="multipart/form-data">
                @csrf
                <div class="d-flex align-items-center mb-1"><strong class="flex-grow-1">Send a template</strong>
                    <button type="button" class="btn-close" data-rchat-sheet-close aria-label="Close"></button></div>
                @if ($wa['templates'] === [])
                    <div class="small text-body-secondary">No approved template on this WhatsApp number yet.</div>
                @else
                    @include('admin.sales.chat._template_fields', ['templates' => $wa['templates'], 'tplJson' => $tplJson, 'idPrefix' => 'xlRchatTpl'])
                    <button type="submit" class="btn btn-sm btn-success w-100 mt-2"><i class="la la-paper-plane"></i><span>Send template</span></button>
                @endif
            </form>
            @if ($wa['window_open'])
                {{-- attach sheet: picture or document with a caption (24-hour window) --}}
                <form method="POST" action="{{ route('waba.inbox.attach', $conv->code) }}" data-rchat-form data-rchat-sheet="attach"
                      class="xl-rchat-sheet d-none" enctype="multipart/form-data">
                    @csrf
                    <div class="d-flex align-items-center mb-1"><strong class="flex-grow-1">Send a picture or document</strong>
                        <button type="button" class="btn-close" data-rchat-sheet-close aria-label="Close"></button></div>
                    <x-ui.upload name="file" id="xlRchatAttachFile" accept=".jpg,.jpeg,.png,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt" :max-kb="102400" class="form-control-sm" required aria-label="Picture or document" />
                    <label class="visually-hidden" for="xlRchatCaption">Caption</label>
                    <input type="text" name="caption" id="xlRchatCaption" maxlength="1024" class="form-control form-control-sm mt-2" placeholder="Caption (optional)">
                    <button type="submit" class="btn btn-sm btn-success w-100 mt-2"><i class="la la-paper-plane"></i><span>Send</span></button>
                </form>
            @endif

            {{-- composer: plain text → WhatsApp (window open); Internal note switch / closed window → internal note on the chat (no @mentions, DEC-363) --}}
            <form method="POST" action="{{ $wa['window_open'] ? route('waba.inbox.reply', $conv->code) : route('utils.chat.remark') }}"
                  class="xl-rchat-compose" data-rchat-compose
                  data-reply-url="{{ $wa['window_open'] ? route('waba.inbox.reply', $conv->code) : '' }}" data-note-url="{{ route('utils.chat.remark') }}"
                  data-note-type="WA_CHAT" data-note-id="{{ $conv->getKey() }}">
                @csrf
                <button type="button" class="xl-rchat-icon" data-rchat-open-sheet="template" aria-label="Send a template" data-xl-tip="Send an approved template"><i class="la la-file-alt" aria-hidden="true"></i></button>
                @if ($wa['window_open'])
                    <button type="button" class="xl-rchat-icon" data-rchat-open-sheet="attach" aria-label="Attach a picture or document" data-xl-tip="Attach a picture or document"><i class="la la-paperclip" aria-hidden="true"></i></button>
                @endif
                <div class="xl-rchat-input">
                    <span class="xl-rchat-mode d-none" data-rchat-mode><i class="la la-sticky-note" aria-hidden="true"></i> Internal note</span>
                    <label class="visually-hidden" for="xlRchatReply">Message</label>
                    <textarea id="xlRchatReply" rows="1" maxlength="4096" required data-rchat-enter data-rchat-autosize
                              placeholder="{{ $wa['window_open'] ? 'Message' : 'Internal note (window closed: send a template)' }}"
                              @if (! $wa['window_open']) data-rchat-note-only @endif></textarea>
                </div>
                <button type="button" class="xl-rchat-icon {{ $wa['window_open'] ? '' : 'active' }}" data-rchat-note-toggle aria-pressed="{{ $wa['window_open'] ? 'false' : 'true' }}"
                        aria-label="Internal note (not sent to the customer)" data-xl-tip="Internal note: seen by the team only, never sent to the customer" @disabled(! $wa['window_open'])><i class="la la-sticky-note" aria-hidden="true"></i></button>
                <button type="submit" class="xl-rchat-send" aria-label="Send"><i class="la la-paper-plane" aria-hidden="true"></i></button>
            </form>
        @endif
    </div>

    {{-- Internal Chat (the record's internal group chat; never sent to the customer; DEC-363) --}}
    <div class="xl-rchat-pane d-none" data-rchat-pane="internal">
        <div class="xl-rchat-wall xl-rchat-thread" data-rchat-team-thread>
            <div class="xl-rchat-system"><i class="la la-users" aria-hidden="true"></i> Internal chat about this record — never sent to the customer. @ to mention a colleague; a locked message is seen only by you, your managers and moderators.</div>
            @foreach ($remarks as $r)
                @php $mine = (int) $r['actor_id'] === $me; @endphp
                <div class="waba-msg {{ $mine ? 'waba-msg-out' : 'waba-msg-in' }}" data-day="{{ $r['time_iso'] ? substr($r['time_iso'], 0, 10) : '' }}">
                    <div class="waba-bubble">
                        @unless ($mine)
                            <div class="waba-msg-sender xl-rchat-name-{{ crc32((string) $r['actor_id']) % 6 }}">{{ $r['actor_name'] }}</div>
                        @endunless
                        @if ($r['removed'])
                            <div class="waba-bubble-body fst-italic text-body-secondary"><i class="la la-ban" aria-hidden="true"></i> Remark removed</div>
                        @else
                            <div class="waba-bubble-body">{!! RecordChatService::mentionHtml($r['body'], $names) !!}</div>
                            @foreach ($r['files'] ?? [] as $f)
                                <x-docs.preview :doc="$f" compact />
                            @endforeach
                        @endif
                        <div class="waba-msg-meta">
                            @if ($r['is_internal'])<i class="la la-lock" aria-hidden="true" title="Managers only"></i>@endif
                            {{ $r['time_iso'] ? \Illuminate\Support\Carbon::parse($r['time_iso'])->format('H:i') : '' }}
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        @if ($panel['internal']['ref_type'])
            <form method="POST" action="{{ route('utils.chat.remark') }}" data-rchat-form data-rchat-sheet="team-file" class="xl-rchat-sheet d-none" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="ref_type" value="{{ $panel['internal']['ref_type'] }}">
                <input type="hidden" name="ref_id" value="{{ $panel['id'] }}">
                <div class="d-flex align-items-center mb-1"><strong class="flex-grow-1">Share a file in the internal chat</strong>
                    <button type="button" class="btn-close" data-rchat-sheet-close aria-label="Close"></button></div>
                <x-ui.upload name="file" id="xlRchatTeamFile" class="form-control-sm" required aria-label="File" />
                <label class="visually-hidden" for="xlRchatTeamCaption">Note</label>
                <input type="text" name="body" id="xlRchatTeamCaption" maxlength="5000" class="form-control form-control-sm mt-2" placeholder="Note (optional)">
                <button type="submit" class="btn btn-sm btn-warning w-100 mt-2"><i class="la la-paper-plane"></i><span>Share</span></button>
            </form>
            <form method="POST" action="{{ route('utils.chat.remark') }}" data-rchat-form class="xl-rchat-compose">
                @csrf
                <input type="hidden" name="ref_type" value="{{ $panel['internal']['ref_type'] }}">
                <input type="hidden" name="ref_id" value="{{ $panel['id'] }}">
                <input type="hidden" name="internal" value="0" data-rchat-internal-value>
                <button type="button" class="xl-rchat-icon" data-rchat-open-sheet="team-file" aria-label="Share a file" data-xl-tip="Share a file in the internal chat"><i class="la la-paperclip" aria-hidden="true"></i></button>
                <div class="xl-rchat-input">
                    <label class="visually-hidden" for="xlRchatNote">Internal chat message</label>
                    <textarea name="body" id="xlRchatNote" rows="1" maxlength="5000" required data-rchat-enter data-rchat-mention data-rchat-autosize placeholder="Internal message · @ to mention"></textarea>
                </div>
                <button type="button" class="xl-rchat-icon" data-rchat-internal-toggle aria-pressed="false"
                        aria-label="Managers only: you, your managers and moderators" data-xl-tip="Managers only: only you, your managers and moderators see it"><i class="la la-lock-open" aria-hidden="true"></i></button>
                <button type="submit" class="xl-rchat-send xl-rchat-send-team" aria-label="Send"><i class="la la-paper-plane" aria-hidden="true"></i></button>
            </form>
        @endif
    </div>
    <div class="xl-rchat-error" data-rchat-error role="alert"></div>
    <div class="xl-rchat-mentions d-none" data-rchat-mention-list role="listbox" aria-label="Mention a colleague"></div>
</div>
