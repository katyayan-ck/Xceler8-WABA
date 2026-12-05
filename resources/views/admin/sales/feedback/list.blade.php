@extends(backpack_view('blank'))

@section('title', $title)

{{-- CRM feedback work-list (DEC-148): the records of one survey with their feedback status; "Take feedback" opens the
     survey. Server-side filter / search / paging (the enquiry list is large). --}}
@section('content')
<x-ui.page-header :title="$title" pretitle="CRM Sales · Feedback">
    @can('sls.cncn.vw')
        <a href="{{ route('sales.concerns.index', $survey) }}" class="btn btn-outline-secondary btn-sm"><i class="la la-exclamation-triangle me-1" aria-hidden="true"></i> {{ __('feedback.titles.concerns_stage', ['stage' => __('feedback.stages.'.$survey)]) }}</a>
    @endcan
</x-ui.page-header>

<div class="card">
    <div class="card-body border-bottom py-3">
        <form method="GET" action="{{ route('sales.feedback.index', $survey) }}" class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label for="status" class="form-label">Feedback</label>
                <select name="status" id="status" class="form-select" onchange="this.form.submit()">
                    @foreach (['PENDING', 'DONE', 'ALL'] as $s)
                        <option value="{{ $s }}" @selected($status === $s)>{{ __('feedback.statuses.'.$s) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-6">
                <label for="q" class="form-label">Search</label>
                <input type="search" name="q" id="q" value="{{ $search }}" class="form-control" placeholder="Name, mobile or number">
            </div>
            <div class="col-12 col-md-3">
                <button type="submit" class="btn btn-primary w-100"><i class="la la-search me-1" aria-hidden="true"></i> Show</button>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-vcenter card-table mb-0">
            <thead>
                <tr>
                    <th>{{ __('feedback.fields.reference') }}</th>
                    <th>{{ __('feedback.fields.customer') }}</th>
                    <th>{{ __('feedback.fields.mobile') }}</th>
                    <th>Date</th>
                    <th>Vehicle</th>
                    <th>Stage</th>
                    <th>Feedback</th>
                    <th>Last call</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <td>{{ $row['ref'] }}</td>
                        <td>{{ $row['name'] ?: '—' }}</td>
                        <td>{{ $row['mobile'] ?: '—' }}</td>
                        <td>{{ $row['date'] ? site_date($row['date']) : '—' }}</td>
                        <td>{{ $row['vehicle'] ?: '—' }}</td>
                        <td>{{ $row['stage'] ?: '—' }}</td>
                        <td>
                            <span class="badge {{ ['DONE' => 'bg-success', 'ATTEMPTED' => 'bg-warning', 'PENDING' => 'bg-secondary'][$row['status']] }} text-white">{{ __('feedback.statuses.'.$row['status']) }}</span>
                        </td>
                        <td class="small">
                            @if ($row['last'])
                                {{ config('crm_feedback.call_outcomes.'.$row['last']->call_outcome) }} · {{ site_datetime($row['last']->answered_at) }}
                                @if ($row['calls'] > 1) <span class="text-secondary">({{ $row['calls'] }} calls)</span> @endif
                            @else
                                —
                            @endif
                        </td>
                        <td class="text-end">{!! $row['action'] !!}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-secondary py-4">Nothing to show for this filter.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span class="text-secondary small">{{ number_format($page->total()) }} records</span>
        {{ $page->links() }}
    </div>
</div>
@endsection
