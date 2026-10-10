@extends(backpack_view('blank'))

@section('title', $title)

{{-- My communications (owner 04-10, DEC-102): Inbox / Outbox, one tab per channel; the user's own items only.
     Badges: inbox = unread, outbox = failed sends; box totals on the switch, per channel on the tabs. --}}
@php
    $icons = ['notifications' => 'la-bell', 'alerts' => 'la-exclamation-triangle', 'messages' => 'la-envelope',
        'chat' => 'la-comments', 'whatsapp' => 'la-whatsapp'];
    $badge = fn (int $n) => $n > 99 ? '99+' : (string) $n;
@endphp
@section('content')
<div class="container-fluid">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div>
            <div class="small text-secondary text-uppercase">My account</div>
            <h2 class="page-title m-0">My communications</h2>
        </div>
        <div class="btn-group" role="group" aria-label="Inbox or outbox">
            @foreach (['inbox' => ['Inbox', 'la-inbox'], 'outbox' => ['Outbox', 'la-paper-plane']] as $code => [$label, $icon])
                <a href="{{ route('utils.mycomms.index', ['box' => $code]) }}" class="btn {{ $box === $code ? 'btn-primary' : 'btn-outline-primary' }}">
                    <i class="la {{ $icon }} me-1"></i>{{ $label }}
                    @if ($counts[$code.'_total'] > 0)
                        <span class="badge bg-red text-white ms-1">{{ $badge($counts[$code.'_total']) }}</span>
                    @endif
                </a>
            @endforeach
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <ul class="nav nav-tabs card-header-tabs xl-tabs-scroll" role="tablist">
                @foreach ($channels[$box] as $code => $label)
                    <li class="nav-item">
                        <a class="nav-link {{ $channel === $code ? 'active' : '' }}" href="{{ route('utils.mycomms.index', ['box' => $box, 'channel' => $code]) }}"
                           @if ($channel === $code) aria-current="page" @endif>
                            <i class="la {{ $icons[$code] ?? 'la-circle' }} me-1"></i>{{ $label }}
                            @if (($counts[$box][$code] ?? 0) > 0)
                                <span class="badge bg-red text-white ms-1">{{ $badge($counts[$box][$code]) }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>

        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>{{ $box === 'inbox' ? 'From' : 'To' }}</th>
                        <th>Subject</th>
                        <th class="w-50">Message</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr class="{{ $row['unread'] ? 'fw-bold' : '' }}">
                            <td class="text-nowrap">{{ $row['when'] ? site_datetime($row['when']) : '—' }}</td>
                            <td>{{ $row['party'] ?: '—' }}</td>
                            <td>{{ $row['subject'] ?: '—' }}</td>
                            <td class="text-secondary">{{ \Illuminate\Support\Str::limit(strip_tags($row['preview']), 160) ?: '—' }}</td>
                            <td>@if ($row['status'])<span class="badge bg-secondary-lt">{{ $row['status'] }}</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-4">Nothing here yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($rows->hasPages())
            <div class="card-footer">{{ $rows->links() }}</div>
        @endif
    </div>

    @if ($box === 'inbox' && in_array($channel, ['notifications', 'alerts', 'messages'], true))
        <p class="small text-secondary mt-2">To mark as read or archive, open <a href="{{ route('utils.inbox.index', ['kind' => ['notifications' => 'N', 'alerts' => 'A', 'messages' => 'M'][$channel]]) }}">the inbox actions</a>.</p>
    @endif
</div>
@endsection
