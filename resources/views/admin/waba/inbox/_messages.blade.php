{{--
    WABA inbox: message bubbles (also returned alone by waba.inbox.messages for polling). $messages (oldest first).
    Text keeps WhatsApp formatting (*bold*, _italic_, ~strike~); links open in a new tab.
--}}
@php
    $format = fn (?string $text) => preg_replace(
        ['/\*([^*\n]+)\*/', '/(?<![A-Za-z0-9])_([^_\n]+)_(?![A-Za-z0-9])/', '/~([^~\n]+)~/', '/(https?:\/\/[^\s<]+)/'],
        ['<strong>$1</strong>', '<em>$1</em>', '<s>$1</s>', '<a href="$1" target="_blank" rel="noopener">$1</a>'],
        e((string) $text),
    );
    $ticks = ['SENT' => 'la-check', 'DELIVERED' => 'la-check-double', 'READ' => 'la-check-double text-primary', 'FAILED' => 'la-exclamation-circle text-danger'];
    // DEC-357: who sent each of our messages (the customer sees one number; the team sees the sender) — one query
    $senders = \App\Models\User::query()->whereIn('username', collect($messages)->pluck('sent_by')->filter()->unique()->values()->all())->get()
        ->mapWithKeys(fn ($u) => [strtolower((string) $u->username) => $u->display_name ?: $u->username])->all();
@endphp
@foreach ($messages as $m)
    <div class="waba-msg waba-msg-{{ strtolower($m->direction) }}" data-msg-id="{{ $m->id }}" data-day="{{ $m->created_at?->toDateString() }}">
        <div class="waba-bubble">
            @if ($m->direction === 'OUT' && $m->sent_by && isset($senders[strtolower($m->sent_by)]))
                <div class="waba-msg-sender">{{ $senders[strtolower($m->sent_by)] }}</div>
            @endif
            @if ($m->type === 'template')
                <div class="small text-body-secondary mb-1"><i class="la la-bullhorn me-1"></i>{{ $m->template_name }}
                    @if ($m->campaign) · <a href="{{ route('waba.campaigns.show', $m->campaign->code) }}">{{ $m->campaign->name }}</a>@endif
                </div>
            @endif
            @if ($m->isMedia())
                @php $src = route('waba.inbox.media', $m->id); @endphp
                <div class="waba-msg-media">
                    @if (in_array($m->type, ['image', 'sticker'], true))
                        <a href="{{ $src }}" target="_blank" rel="noopener"><img src="{{ $src }}" alt="{{ $m->type }}" loading="lazy"></a>
                    @elseif ($m->type === 'video')
                        <video controls preload="none" src="{{ $src }}"></video>
                    @elseif ($m->type === 'audio')
                        <audio controls preload="none" src="{{ $src }}"></audio>
                    @else
                        <a href="{{ $src }}" target="_blank" rel="noopener" class="d-flex align-items-center gap-2">
                            <i class="la la-file-alt fs-2"></i><span class="text-truncate">{{ $m->media_name ?: 'Document' }}</span>
                        </a>
                    @endif
                </div>
            @elseif ($m->type === 'location')
                <div class="mb-1"><i class="la la-map-marker text-danger me-1"></i>Location</div>
            @endif
            @if ($m->body !== null && $m->body !== '')
                <div class="waba-bubble-body">{!! $format($m->body) !!}</div>
            @endif
            @if ($m->type === 'location' && isset($m->payload['location']['latitude']))
                <a class="small" target="_blank" rel="noopener" href="https://maps.google.com/?q={{ $m->payload['location']['latitude'] }},{{ $m->payload['location']['longitude'] }}">Open in Maps</a>
            @endif
            @if ($m->direction === 'OUT' && ! empty($m->payload['testing_to']))
                <div class="small text-warning" title="WABA_MODE=testing: sent to the test number, not to the customer"><i class="la la-flask me-1"></i>Testing: sent to +{{ $m->payload['testing_to'] }}</div>
            @endif
            <div class="waba-msg-meta">
                {{ $m->created_at?->isToday() ? $m->created_at->format('H:i') : site_datetime($m->created_at, '') }}
                @if ($m->direction === 'OUT')
                    <i class="la {{ $ticks[$m->status] ?? 'la-clock' }}" data-msg-status="{{ $m->status }}" title="{{ $m->status }}{{ $m->error_message ? ': '.$m->error_message : '' }}"></i>
                @endif
            </div>
            @if ($m->status === 'FAILED' && $m->error_message)
                <div class="small text-danger">{{ $m->error_message }}</div>
            @endif
        </div>
    </div>
@endforeach
