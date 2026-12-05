@extends(backpack_view('blank'))

@section('title', $title)

{{--
    One internal concern (DEC-163): the feedback answers, the customer and record, the consultant and upline, the
    remarks history (Chat, with files), documents and calls (Telephony, recordings on the timeline), and the closure.
--}}
@section('content')
@php($statuses = (array) config('crm_feedback.concern_statuses'))
@php($open = $concern->concern_status === 'OPEN')
<x-ui.page-header :title="$title" pretitle="CRM Sales · Concerns · Internal · {{ __('feedback.stages.'.$stage) }}" :pretitle-url="route('sales.concerns.index', $stage)">
    <span class="badge {{ $open ? 'bg-warning-lt' : ($concern->concern_status === 'CLOSED_DISSATISFIED' ? 'bg-danger-lt' : 'bg-success-lt') }}">{{ $statuses[$concern->concern_status] ?? $concern->concern_status }}</span>
    <x-telephony.click-to-call :person="$concern->mobile" :ref="$concern" label="Call customer" />
</x-ui.page-header>

@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-header"><h3 class="card-title">{{ __('feedback.fields.answers') }}</h3></div>
            <div class="card-body">
                <p class="text-secondary small mb-2">{{ $definition['title'] ?? $concern->survey }} · {{ site_datetime($concern->answered_at) }} · {{ $concern->user?->display_name }}</p>
                <dl class="mb-0">
                    @foreach ($answers as $pair)
                        <dt class="small text-secondary">{{ $pair['question'] }}</dt>
                        <dd class="mb-2">{{ $pair['answer'] !== '' ? $pair['answer'] : '—' }}</dd>
                    @endforeach
                </dl>
            </div>
        </div>

        @if ($open && $canEdit)
            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">Close the concern</h3></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('sales.concerns.close', $concern->id) }}" class="row g-2">
                        @csrf
                        <div class="col-12 col-md-5">
                            <label for="concern_status" class="form-label required">{{ __('feedback.fields.concern_outcome') }}</label>
                            <select name="concern_status" id="concern_status" class="form-select" required>
                                <option value="">— choose —</option>
                                <option value="CLOSED_SATISFIED" @selected(old('concern_status') === 'CLOSED_SATISFIED')>{{ $statuses['CLOSED_SATISFIED'] }}</option>
                                <option value="CLOSED_DISSATISFIED" @selected(old('concern_status') === 'CLOSED_DISSATISFIED')>{{ $statuses['CLOSED_DISSATISFIED'] }}</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-7">
                            <label for="concern_remarks" class="form-label required">{{ __('feedback.fields.concern_remarks') }}</label>
                            <input type="text" name="concern_remarks" id="concern_remarks" maxlength="2000" class="form-control" value="{{ old('concern_remarks') }}" required>
                        </div>
                        <div class="col-12 text-end">
                            <button type="submit" class="btn btn-primary"><i class="la la-check me-1" aria-hidden="true"></i> Close concern</button>
                        </div>
                    </form>
                    <p class="small text-secondary mt-2 mb-0">Customer not reachable or follow-up needed? Leave it open and add a remark below.</p>
                </div>
            </div>
        @elseif (! $open)
            <div class="card mb-3">
                <div class="card-body small">
                    <strong>{{ $statuses[$concern->concern_status] ?? $concern->concern_status }}</strong>
                    · {{ site_datetime($concern->concern_closed_at) }}
                    <div class="mt-1">{{ $concern->concern_remarks }}</div>
                </div>
            </div>
        @endif

        <x-chat.thread :model="$concern" title="Remarks, calls and history" :composer="$canEdit" />
    </div>

    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-header"><h3 class="card-title">{{ __('feedback.fields.customer') }}</h3></div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-5">{{ __('feedback.fields.reference') }}</dt><dd class="col-7">{{ $concern->subject_ref }}</dd>
                    <dt class="col-5">{{ __('feedback.fields.customer') }}</dt><dd class="col-7">{{ $concern->customer_name ?: '—' }}</dd>
                    <dt class="col-5">{{ __('feedback.fields.mobile') }}</dt><dd class="col-7">{{ $concern->mobile ?: '—' }}</dd>
                    <dt class="col-5">{{ __('feedback.fields.age') }}</dt><dd class="col-7">{{ $age }} {{ \Illuminate\Support\Str::plural('day', $age) }}</dd>
                </dl>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><h3 class="card-title">{{ __('feedback.fields.consultant') }} &amp; {{ strtolower(__('feedback.fields.upline')) }}</h3></div>
            <div class="list-group list-group-flush">
                @if ($people['consultant'])
                    <div class="list-group-item small">
                        <strong>{{ $people['consultant']['name'] }}</strong>
                        <div class="text-secondary">{{ $people['consultant']['designation'] }} · {{ __('feedback.fields.consultant') }}</div>
                    </div>
                    @foreach ($people['upline'] as $person)
                        <div class="list-group-item small">
                            {{ $person['name'] }}
                            <div class="text-secondary">{{ $person['designation'] }}</div>
                        </div>
                    @endforeach
                @else
                    <div class="list-group-item small text-secondary">The record has no sales consultant.</div>
                @endif
            </div>
        </div>

        <x-docs.uploader :model="$concern" title="Documents / proofs" />
    </div>
</div>
@endsection
