@extends(backpack_view('blank'))

@section('title', $title)

{{-- Concerns → Internal, one stage (DEC-163): concerns raised by CRM feedback calls; open ones oldest first. --}}
@section('content')
@php($statuses = (array) config('crm_feedback.concern_statuses'))
<x-ui.page-header :title="$title" pretitle="CRM Sales · Concerns · Internal">
    <div class="btn-group btn-group-sm" role="group" aria-label="Stages">
        @foreach ((array) __('feedback.stages') as $slug => $label)
            @php($code = \App\Services\Sales\Feedback\FeedbackSubjects::SLUGS[$slug])
            <a href="{{ route('sales.concerns.index', $slug) }}" class="btn {{ $slug === $stage ? 'btn-primary' : 'btn-outline-secondary' }}">
                {{ $label }} <span class="badge {{ $slug === $stage ? 'bg-primary-lt' : 'bg-secondary-lt' }} ms-1">{{ $counts[$code] ?? 0 }}</span>
            </a>
        @endforeach
    </div>
</x-ui.page-header>

<div class="card">
    <div class="card-body border-bottom py-3">
        <form method="GET" action="{{ route('sales.concerns.index', $stage) }}" class="row g-2 align-items-end">
            <div class="col-12 col-md-4">
                <label for="status" class="form-label">{{ __('feedback.fields.concern_status') }}</label>
                <select name="status" id="status" class="form-select" onchange="this.form.submit()">
                    @foreach (\App\Services\Sales\Feedback\ConcernService::FILTERS as $s)
                        <option value="{{ $s }}" @selected($status === $s)>{{ $s === 'ALL' ? __('feedback.statuses.ALL') : $statuses[$s] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-5">
                <label for="q" class="form-label">Search</label>
                <input type="search" name="q" id="q" value="{{ $search }}" class="form-control" placeholder="Reference, customer or mobile">
            </div>
            <div class="col-12 col-md-3">
                <button type="submit" class="btn btn-outline-primary w-100"><i class="la la-search me-1" aria-hidden="true"></i> Search</button>
            </div>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-vcenter card-table mb-0">
            <thead>
                <tr>
                    <th>{{ __('feedback.fields.reference') }}</th>
                    <th>{{ __('feedback.fields.customer') }}</th>
                    <th>Answer</th>
                    <th>Feedback call</th>
                    <th>{{ __('feedback.fields.age') }}</th>
                    <th>{{ __('feedback.fields.concern_status') }}</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    @php($c = $row['concern'])
                    @php($def = (array) config('crm_feedback.surveys.'.$c->survey))
                    <tr>
                        <td>{{ $c->subject_ref }}</td>
                        <td>{{ $c->customer_name ?: '—' }}<div class="small text-secondary">{{ $c->mobile }}</div></td>
                        <td class="small">
                            @if ($c->rating)
                                {{ config('crm_feedback.ratings.'.$c->rating)[0] ?? $c->rating }}
                            @elseif ($c->satisfaction)
                                {{ config('crm_feedback.satisfaction.'.$c->satisfaction)[0] ?? $c->satisfaction }}
                            @endif
                            <div class="text-secondary">{{ collect($c->reasons ?? [])->map(fn ($r) => $def['reasons'][$r][0] ?? $r)->implode(', ') }}</div>
                        </td>
                        <td class="small">{{ site_datetime($c->answered_at) }}<div class="text-secondary">{{ $c->user?->display_name }}</div></td>
                        <td class="small">{{ $row['age'] }} {{ \Illuminate\Support\Str::plural('day', $row['age']) }}</td>
                        <td>
                            <span class="badge {{ $c->concern_status === 'OPEN' ? 'bg-warning-lt' : ($c->concern_status === 'CLOSED_DISSATISFIED' ? 'bg-danger-lt' : 'bg-success-lt') }}">{{ $statuses[$c->concern_status] ?? $c->concern_status }}</span>
                        </td>
                        <td class="text-end">{!! $row['action'] !!}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-secondary py-4">No concerns for this filter.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer">{{ $page->links() }}</div>
</div>
@endsection
