@extends(backpack_view('blank'))

@section('title', $title)

{{-- WABA → Campaigns: every campaign with its status and delivery counts. --}}
@section('content')
<div class="container-xl">
    <x-ui.page-header :title="$title" pretitle="WhatsApp · Marketing">
        <a href="{{ route('waba.campaigns.create') }}" class="btn btn-primary btn-sm"><i class="la la-plus me-1"></i>New campaign</a>
    </x-ui.page-header>
    @include('admin.waba._partials.errors')

    <div class="card">
        <div class="card-header">
            <form method="GET" class="xl-toolbar w-100">
                <x-ui.select name="status" :options="array_combine(\App\Models\Waba\WabaCampaign::STATUSES, \App\Models\Waba\WabaCampaign::STATUSES)" :selected="request('status')" placeholder="All statuses" />
                <x-ui.select name="purpose" :options="$purposes" :selected="request('purpose')" placeholder="All purposes" />
                <input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Campaign name…">
                <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="la la-filter me-1"></i>Filter</button>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter card-table table-sm">
                <thead>
                    <tr>
                        <th>Campaign</th>
                        <th>Purpose</th>
                        <th>Account</th>
                        <th>Template</th>
                        <th>Status</th>
                        <th class="text-end">Contacts</th>
                        <th class="text-end">Sent</th>
                        <th class="text-end">Delivered</th>
                        <th class="text-end">Read</th>
                        <th class="text-end">Replied</th>
                        <th class="text-end">Failed</th>
                        <th>When</th>
                        <th class="w-1"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($campaigns as $c)
                        <tr>
                            <td class="fw-semibold"><a href="{{ route('waba.campaigns.show', $c->code) }}">{{ $c->name }}</a>
                                <div class="small text-body-secondary">{{ $c->contact_source === 'EXCEL' ? 'Excel upload' : 'Pasted list' }}</div></td>
                            <td>{{ $c->purposeLabel() ?? '—' }}</td>
                            <td>{{ $c->account?->name ?? '—' }}</td>
                            <td class="waba-mono">{{ $c->template?->name ?? '—' }}</td>
                            <td>
                                <span class="badge bg-{{ $c->statusTone() }}-lt">{{ $c->status }}</span>
                                @if ($c->status === 'RUNNING')<progress class="waba-progress mt-1" max="100" value="{{ $c->progress() }}" aria-label="{{ $c->progress() }}% sent"></progress>@endif
                            </td>
                            <td class="text-end">{{ number_format($c->total_count) }}</td>
                            <td class="text-end">{{ number_format($c->sent_count) }}</td>
                            <td class="text-end">{{ number_format($c->delivered_count) }}</td>
                            <td class="text-end">{{ number_format($c->read_count) }}</td>
                            <td class="text-end">{{ number_format($c->replied_count) }}@if ($c->sent_count) <span class="small text-body-secondary">· {{ $c->rate($c->replied_count) }}%</span>@endif</td>
                            <td class="text-end {{ $c->failed_count ? 'text-danger' : '' }}">{{ number_format($c->failed_count) }}</td>
                            <td class="small text-body-secondary">
                                @if ($c->status === 'SCHEDULED') {{ site_datetime($c->scheduled_at, '—') }}
                                @elseif ($c->started_at) {{ site_datetime($c->started_at) }}
                                @else created {{ site_date($c->created_at, '—') }} @endif
                            </td>
                            <td>
                                <div class="xl-row-actions">
                                    <x-ui.row-action action="view" :href="route('waba.campaigns.show', $c->code)" tip="Open the campaign" />
                                    <x-ui.row-action action="download" :href="route('waba.campaigns.report', $c->code)" tip="Download the delivery report (CSV)" />
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="13" class="text-center text-body-secondary py-5">
                                <i class="la la-bullhorn fs-1 d-block mb-2"></i>No campaigns yet. <a href="{{ route('waba.campaigns.create') }}">Create the first one</a>.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($campaigns->hasPages())
            <div class="card-footer">{{ $campaigns->links() }}</div>
        @endif
    </div>
</div>
@endsection

@include('admin.waba._partials.styles')
