{{-- WABA inbox: the conversation list (also returned alone by waba.inbox.list for polling). $conversations, $activeCode,
     $tabCounts (DEC-333: the tab badges, read by the page script after each refresh) --}}
@isset($tabCounts)<div hidden data-tab-counts="{{ json_encode($tabCounts) }}"></div>@endisset
@forelse ($conversations as $c)
    <a href="{{ route('waba.inbox.show', [$c->code] + request()->only('q', 'account', 'tab', 'sort')) }}" class="waba-conv {{ (string) $activeCode === $c->code ? 'active' : '' }}" data-conv-id="{{ $c->code }}">
        <span class="avatar avatar-sm rounded-circle bg-green-lt">{{ $c->initials() }}</span>
        <span class="waba-conv-main">
            <span class="d-flex justify-content-between gap-2">
                <span class="text-truncate {{ $c->unread_count ? 'fw-bold' : 'fw-semibold' }}">{{ $c->displayName() }}</span>
                <span class="small text-body-secondary text-nowrap">{{ $c->last_message_at?->isToday() ? $c->last_message_at->format('H:i') : site_date($c->last_message_at, '') }}</span>
            </span>
            <span class="d-flex justify-content-between gap-2 align-items-center">
                <span class="waba-conv-preview">
                    @if ($c->last_direction === 'OUT')<i class="la la-reply"></i>@endif
                    {{ $c->last_message_preview ?? 'No messages yet' }}
                </span>
                @if ($ends = $c->windowEndsAt())
                    {{-- DEC-371: how long a free-text reply is still allowed --}}
                    <span class="badge {{ $ends->lte(now()->addHours(\App\Services\Waba\WabaDashboardService::CLOSING_SOON_HOURS)) ? 'bg-red-lt' : 'bg-orange-lt' }} text-nowrap" data-xl-tip="Reply window closes {{ $ends->format('d-m H:i') }}">closes in {{ max(1, (int) ceil(now()->diffInMinutes($ends) / 60)) }} h</span>
                @endif
                @if ($c->unread_count)
                    <span class="badge bg-green text-green-fg">{{ $c->unread_count }}</span>
                @endif
            </span>
            <span class="waba-conv-account">{{ $c->name ? '+'.$c->phone.' · ' : '' }}{{ $c->account?->name }}@if ($c->enquiry_ref) · <i class="la la-link" aria-hidden="true"></i> {{ $c->enquiry_ref }}@if ($c->link_kind) <span class="badge {{ $c->link_kind === 'FRESH' ? 'bg-green-lt' : 'bg-azure-lt' }}">{{ $c->link_kind === 'FRESH' ? 'Fresh' : 'Existing' }}</span>@endif@elseif (in_array($c->link_status, ['UNMATCHED', 'ERROR'], true)) · <span class="text-warning">unassigned</span>@endif</span>
        </span>
    </a>
@empty
    <div class="text-center text-body-secondary p-4">
        <i class="la la-inbox fs-1 d-block mb-2"></i>
        No conversations. Customer messages appear here once the webhook is set up; campaign messages appear too.
    </div>
@endforelse
