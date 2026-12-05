@extends(backpack_view('blank'))

{{--
    WhatsApp → Dashboard (DEC-291 phase 6, WhatsApp MOM point 5): the campaign view — totals, delivered / read / replied
    rates and one row per campaign of the period. $board (WabaDashboardService::campaigns), $from, $to, $account, $accounts.
--}}
@section('title', $title)

@section('content')
@php
    $t = $board['totals'];
@endphp
<div class="container-xl">
    <x-ui.page-header :title="$title" pretitle="WhatsApp" :pretitle-url="route('waba.campaigns.index')">
        <a href="{{ route('waba.campaigns.index') }}" class="btn btn-sm btn-outline-primary"><i class="la la-bullhorn" aria-hidden="true"></i><span>Campaigns</span></a>
    </x-ui.page-header>

    <form method="GET" action="{{ route('waba.dashboard.index') }}" class="card card-body mb-3" data-xl="off">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label class="form-label" for="xl-from">From</label>
                <x-ui.date name="from" id="xl-from" :value="$from->format('Y-m-d')" />
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label" for="xl-to">To</label>
                <x-ui.date name="to" id="xl-to" :value="$to->format('Y-m-d')" />
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label" for="xl-account">WhatsApp account</label>
                <x-ui.select name="account" id="xl-account" :options="$accounts" :selected="$account" placeholder="All accounts" />
            </div>
            <div class="col-12 col-md-2">
                <button type="submit" class="btn btn-sm btn-outline-primary w-100"><i class="la la-filter" aria-hidden="true"></i><span>Show</span></button>
            </div>
        </div>
    </form>

    <div class="row g-2 mb-3 text-center">
        @foreach ([['Campaigns', $t['campaigns'], '', null], ['Contacts', $t['total_count'], '', null], ['Sent', $t['sent_count'], 'text-primary', null],
                   ['Delivered', $t['delivered_count'], 'text-teal', $t['delivered_rate']], ['Read', $t['read_count'], 'text-success', $t['read_rate']],
                   ['Replied', $t['replied_count'], 'text-indigo', $t['replied_rate']], ['Failed', $t['failed_count'], 'text-danger', null],
                   ['Pending', $t['pending_count'], 'text-warning', null]] as [$label, $n, $tone, $rate])
            <div class="col-6 col-md">
                <div class="card card-sm"><div class="card-body">
                    <div class="h2 mb-0 {{ $tone }}">{{ number_format($n) }}</div>
                    <div class="small text-body-secondary">{{ $label }}@if ($rate !== null) · {{ $rate }}%@endif</div>
                </div></div>
            </div>
        @endforeach
    </div>

    <div class="card">
        <div class="card-header"><h3 class="card-title">Campaigns from {{ site_date($from) }} to {{ site_date($to) }}</h3></div>
        <div class="table-responsive">
            <table class="table table-sm table-vcenter card-table">
                <thead>
                    <tr>
                        <th>Campaign</th><th>Account</th><th>Status</th><th>When</th>
                        <th class="text-end">Contacts</th><th class="text-end">Sent</th><th class="text-end">Delivered</th>
                        <th class="text-end">Read</th><th class="text-end">Replied</th><th class="text-end">Failed</th><th class="text-end">Pending</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($board['campaigns'] as $c)
                        <tr>
                            <td><a href="{{ route('waba.campaigns.show', $c['code']) }}">{{ $c['name'] }}</a>
                                <progress class="waba-progress mt-1" max="100" value="{{ $c['progress'] }}" aria-label="{{ $c['progress'] }}% handled"></progress></td>
                            <td>{{ $c['account'] }}</td>
                            <td><span class="badge bg-{{ $c['tone'] }}-lt">{{ $c['status'] }}</span></td>
                            <td class="small text-body-secondary">{{ site_datetime($c['when'], '—') }}</td>
                            <td class="text-end">{{ number_format($c['total']) }}</td>
                            <td class="text-end">{{ number_format($c['sent']) }}</td>
                            <td class="text-end">{{ number_format($c['delivered']) }} <span class="small text-body-secondary">· {{ $c['delivered_rate'] }}%</span></td>
                            <td class="text-end">{{ number_format($c['read']) }} <span class="small text-body-secondary">· {{ $c['read_rate'] }}%</span></td>
                            <td class="text-end">{{ number_format($c['replied']) }} <span class="small text-body-secondary">· {{ $c['replied_rate'] }}%</span></td>
                            <td class="text-end {{ $c['failed'] ? 'text-danger' : '' }}">{{ number_format($c['failed']) }}</td>
                            <td class="text-end">{{ number_format($c['pending']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="11" class="text-center text-body-secondary py-5">
                            <i class="la la-chart-bar fs-1 d-block mb-2" aria-hidden="true"></i>
                            No campaign started in this period. <a href="{{ route('waba.campaigns.create') }}">Start a campaign</a>.
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@include('admin.waba._partials.styles')
@endsection
