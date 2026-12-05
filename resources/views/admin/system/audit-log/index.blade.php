@extends(backpack_view('blank'))

@section('title', $title)

{{-- System → Audit log (to-do S14, DEC-108): who changed what, read-only. Tabs: records (model audits) / settings. --}}
@section('content')
@php
    $max = \App\Services\IAM\AuditLogService::VALUE_MAX;
    $events = ['created' => 'Created', 'updated' => 'Updated', 'deleted' => 'Deleted', 'restored' => 'Restored'];
    $tone = ['created' => 'bg-success-lt', 'updated' => 'bg-blue-lt', 'deleted' => 'bg-danger-lt', 'restored' => 'bg-warning-lt'];
@endphp
<div class="container-fluid">
    <x-ui.page-header :title="$title" pretitle="System" />

    <ul class="nav nav-tabs mb-3" role="tablist">
        <li class="nav-item"><a class="nav-link {{ $tab === 'records' ? 'active' : '' }}" href="{{ route('system.audit-log.index', ['tab' => 'records']) }}">Records</a></li>
        <li class="nav-item"><a class="nav-link {{ $tab === 'settings' ? 'active' : '' }}" href="{{ route('system.audit-log.index', ['tab' => 'settings']) }}">Settings</a></li>
    </ul>

    <form method="GET" action="{{ route('system.audit-log.index') }}" class="card mb-3">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div class="card-body row g-2 align-items-end">
            @if ($tab === 'records')
                <div class="col-md-3">
                    <label for="xl-type" class="form-label small">Record type</label>
                    <x-ui.select name="type" :options="$types" :selected="$filters['type'] ?? null" placeholder="Any" />
                </div>
                <div class="col-md-1">
                    <label for="f-id" class="form-label small">Record id</label>
                    <input type="text" id="f-id" name="id" maxlength="64" class="form-control" value="{{ $filters['id'] ?? '' }}">
                </div>
                <div class="col-md-2">
                    <label for="xl-event" class="form-label small">Change</label>
                    <x-ui.select name="event" :options="$events" :selected="$filters['event'] ?? null" placeholder="Any" />
                </div>
            @else
                <div class="col-md-4">
                    <label for="f-key" class="form-label small">Setting key starts with</label>
                    <input type="text" id="f-key" name="key" maxlength="120" class="form-control" placeholder="security." value="{{ $filters['key'] ?? '' }}">
                </div>
            @endif
            <div class="col-md-2">
                <label for="xl-user" class="form-label small">Changed by</label>
                <x-ui.select name="user" :options="$users" :selected="$filters['user'] ?? null" placeholder="Anyone" />
            </div>
            <div class="col-md-1">
                <label for="xl-from" class="form-label small">From</label>
                <x-ui.date name="from" :value="$filters['from'] ?? null" />
            </div>
            <div class="col-md-1">
                <label for="xl-to" class="form-label small">To</label>
                <x-ui.date name="to" :value="$filters['to'] ?? null" />
            </div>
            <div class="col-md-auto d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="la la-filter me-1" aria-hidden="true"></i>Filter</button>
                <a href="{{ route('system.audit-log.index', ['tab' => $tab]) }}" class="btn btn-outline-secondary">Clear</a>
            </div>
        </div>
    </form>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-sm table-vcenter card-table mb-0">
                <thead>
                    <tr><th>When</th><th>Who</th><th>Change</th><th>{{ $tab === 'settings' ? 'Setting' : 'Record' }}</th><th>Old → new</th><th>IP</th></tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td class="text-nowrap">{{ site_datetime($row['when']) }}</td>
                            <td>{{ $row['user'] }}</td>
                            <td><span class="badge {{ $tone[$row['event']] ?? 'bg-secondary-lt' }}">{{ $events[$row['event']] ?? ucfirst($row['event']) }}</span></td>
                            <td class="text-nowrap">{{ $row['type'] }} <span class="text-body-secondary">{{ $row['record'] }}</span></td>
                            <td>
                                @forelse ($row['changes'] as $c)
                                    <div class="small">
                                        @if ($tab === 'records')<span class="fw-semibold">{{ $c['field'] }}</span>: @endif
                                        <span class="text-danger text-decoration-line-through" title="{{ $c['old'] }}">{{ \Illuminate\Support\Str::limit($c['old'], $max) ?: '∅' }}</span>
                                        → <span class="text-success" title="{{ $c['new'] }}">{{ \Illuminate\Support\Str::limit($c['new'], $max) ?: '∅' }}</span>
                                    </div>
                                @empty
                                    <span class="text-body-secondary small">—</span>
                                @endforelse
                            </td>
                            <td class="text-nowrap small text-body-secondary">{{ $row['ip'] ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-body-secondary text-center py-4">No changes match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($rows->hasPages()) <div class="card-footer">{{ $rows->links() }}</div> @endif
    </div>
    <p class="text-body-secondary small mt-2 mb-0">Passwords, tokens and person codes are never stored in the audit. Changes made by imports running in the background are not listed row by row.</p>
</div>
@endsection
