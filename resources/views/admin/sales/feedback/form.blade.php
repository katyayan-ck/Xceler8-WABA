@extends(backpack_view('blank'))

@section('title', $title)

{{-- CRM feedback survey page (DEC-148): the customer, the call outcome, and — when connected — the owner's questions
     (English + Hindi) step by step as config/crm_feedback.php defines; CrmFeedbackService checks the same rules. --}}
@section('content')
@php
    $flow = $definition['flow'];
    $bi = fn (array $t) => '<span class="fw-semibold">'.e($t[0]).'</span><br><span class="text-secondary">'.e($t[1]).'</span>';
    $texts = config('crm_feedback.texts');
    $oldReasons = (array) old('reasons', []);
@endphp
<x-ui.page-header :title="$definition['title']" pretitle="CRM Sales · Feedback" :pretitle-url="route('sales.feedback.index', $survey)" />

@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<div class="card mb-3">
    <div class="card-header"><h3 class="card-title">{{ $about['ref'] }}</h3></div>
    <div class="card-body">
        <dl class="row mb-0">
            @foreach (['Customer' => $about['name'], 'Mobile' => $about['mobile'], 'Vehicle' => $about['vehicle'], 'Stage' => $about['stage'], 'Date' => $about['date'] ? site_date($about['date']) : null] as $label => $value)
                <dt class="col-sm-3 col-lg-2 text-secondary">{{ $label }}</dt>
                <dd class="col-sm-9 col-lg-4">{{ $value ?: '—' }}</dd>
            @endforeach
        </dl>
    </div>
</div>

<form method="POST" action="{{ route('sales.feedback.store', [$survey, $subjectId]) }}" id="feedbackForm" data-xl="off">
    @csrf
    <div class="card mb-3">
        <div class="card-header"><h3 class="card-title">{{ __('feedback.fields.call_outcome') }}</h3></div>
        <div class="card-body">
            <div class="d-flex flex-wrap gap-3">
                @foreach (config('crm_feedback.call_outcomes') as $code => $label)
                    <label class="form-check mb-0" for="outcome_{{ $code }}">
                        <input class="form-check-input" type="radio" name="call_outcome" id="outcome_{{ $code }}" value="{{ $code }}" @checked(old('call_outcome', 'CONNECTED') === $code)>
                        <span class="form-check-label">{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </div>
    </div>

    <div class="card mb-3" data-show="connected">
        <div class="card-header"><h3 class="card-title">Survey</h3></div>
        <div class="card-body">
            @if ($flow === 'delivery')
                <fieldset class="mb-4">
                    <legend class="form-label">{!! $bi($definition['nps_question']) !!}</legend>
                    <div class="btn-group flex-wrap" role="group" aria-label="Recommendation score 0 to 10">
                        @foreach (range(0, 10) as $n)
                            <input type="radio" class="btn-check" name="nps_score" id="nps_{{ $n }}" value="{{ $n }}" @checked((string) old('nps_score') === (string) $n)>
                            <label class="btn btn-outline-primary" for="nps_{{ $n }}">{{ $n }}</label>
                        @endforeach
                    </div>
                    <div class="small text-secondary mt-1">0–6 Detractor · 7–8 Passive · 9–10 Promoter — <span id="npsGroup"></span></div>
                </fieldset>
                <fieldset class="mb-4">
                    <legend class="form-label">{!! $bi($definition['question']) !!}</legend>
                    @foreach (config('crm_feedback.satisfaction') as $code => $t)
                        <label class="form-check" for="sat_{{ $code }}">
                            <input class="form-check-input" type="radio" name="satisfaction" id="sat_{{ $code }}" value="{{ $code }}" @checked(old('satisfaction') === $code)>
                            <span class="form-check-label">{{ $t[0] }} — <span class="text-secondary">{{ $t[1] }}</span></span>
                        </label>
                    @endforeach
                </fieldset>
                <div class="mb-4" data-show="sat-high">
                    <p class="mb-2">{!! $bi($definition['referral']) !!}</p>
                    <div class="row g-2">
                        @foreach (['referral_name', 'referral_mobile', 'referral_email', 'referral_model'] as $f)
                            <div class="col-12 col-md-3">
                                <label for="{{ $f }}" class="form-label">{{ __('feedback.fields.'.$f) }}</label>
                                <input type="{{ $f === 'referral_email' ? 'email' : ($f === 'referral_mobile' ? 'tel' : 'text') }}" name="{{ $f }}" id="{{ $f }}" value="{{ old($f) }}" class="form-control">
                            </div>
                        @endforeach
                    </div>
                </div>
            @else
                @if ($flow === 'rating')
                    <fieldset class="mb-4">
                        <legend class="form-label">{!! $bi($definition['question']) !!}</legend>
                        @foreach (config('crm_feedback.ratings') as $code => $t)
                            <label class="form-check" for="rating_{{ $code }}">
                                <input class="form-check-input" type="radio" name="rating" id="rating_{{ $code }}" value="{{ $code }}" @checked(old('rating') === $code)>
                                <span class="form-check-label">{{ $t[0] }} — <span class="text-secondary">{{ $t[1] }}</span></span>
                            </label>
                        @endforeach
                    </fieldset>
                    <div class="alert alert-success" data-show="rating-excellent">Excellent — the survey ends here. Save it.</div>
                @endif
            @endif

            {{-- the reasons list: rating Poor / Unacceptable, satisfaction Dissatisfied / Very, or always (cancellation) --}}
            <fieldset class="mb-4" data-show="reasons">
                <legend class="form-label">
                    @if ($flow === 'reasons')
                        {!! $bi($definition['question']) !!}
                    @else
                        {!! $bi($texts['sorry']) !!}
                    @endif
                </legend>
                @foreach ($definition['reasons'] as $code => $t)
                    <label class="form-check" for="reason_{{ $code }}">
                        <input class="form-check-input" type="checkbox" name="reasons[]" id="reason_{{ $code }}" value="{{ $code }}" @checked(in_array($code, $oldReasons, true))>
                        <span class="form-check-label">{{ $t[0] }} — <span class="text-secondary">{{ $t[1] }}</span></span>
                    </label>
                @endforeach
            </fieldset>

            <div data-show="remarks">
                <label for="remarks" class="form-label" id="remarksLabel">
                    <span data-label="additional">{!! $bi($texts['additional']) !!}</span>
                    @if ($flow === 'delivery')
                        <span data-label="delivery">{!! $bi($definition['delivery_additional']) !!}</span>
                    @endif
                </label>
                <textarea name="remarks" id="remarks" rows="3" class="form-control" maxlength="2000">{{ old('remarks') }}</textarea>
            </div>
        </div>
    </div>

    <div class="card mb-3" data-show="not-connected">
        <div class="card-body">
            <label for="remarks_attempt" class="form-label">{{ __('feedback.fields.remarks') }}</label>
            <textarea id="remarks_attempt" rows="2" class="form-control" maxlength="2000" placeholder="e.g. switched off, call after 6 pm"></textarea>
        </div>
    </div>

    <div class="d-flex justify-content-end gap-2 mb-4">
        <a href="{{ route('sales.feedback.index', $survey) }}" class="btn btn-outline-secondary">Back</a>
        <button type="submit" class="btn btn-primary"><i class="la la-save me-1" aria-hidden="true"></i> Submit</button>
    </div>
</form>

@if ($history->isNotEmpty())
    <div class="card mb-3">
        <div class="card-header"><h3 class="card-title">Earlier calls</h3></div>
        <div class="table-responsive">
            <table class="table table-sm table-vcenter card-table mb-0">
                <thead><tr><th>When</th><th>CRE</th><th>Outcome</th><th>Answers</th><th>Remarks</th><th>Concern</th></tr></thead>
                <tbody>
                    @foreach ($history as $h)
                        <tr>
                            <td>{{ site_datetime($h->answered_at) }}</td>
                            <td>{{ $h->user?->display_name ?? '—' }}</td>
                            <td>{{ config('crm_feedback.call_outcomes.'.$h->call_outcome) }}</td>
                            <td class="small">
                                @if ($h->rating) {{ config('crm_feedback.ratings.'.$h->rating)[0] ?? $h->rating }} @endif
                                @if ($h->nps_score !== null) NPS {{ $h->nps_score }} ({{ ucfirst(strtolower((string) $h->nps_category)) }}) @endif
                                @if ($h->satisfaction) · {{ config('crm_feedback.satisfaction.'.$h->satisfaction)[0] ?? $h->satisfaction }} @endif
                                @if ($h->reasons) · {{ collect($h->reasons)->map(fn ($r) => $definition['reasons'][$r][0] ?? $r)->implode(', ') }} @endif
                                @if ($h->referral_name) · Referred {{ $h->referral_name }} ({{ $h->referral_mobile }}) @endif
                            </td>
                            <td>{{ $h->remarks ?: '—' }}</td>
                            <td>{{ $h->concern ? ($h->concern_status === 'OPEN' ? 'Open' : 'Closed') : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection

@push('after_scripts')
<script>
    // DEC-148: show the survey steps that follow from the answers (the server checks the same rules)
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('feedbackForm');
        const flow = @json($flow);
        const value = (name) => (form.querySelector('[name="' + name + '"]:checked') || {}).value || '';
        const show = (key, on) => form.querySelectorAll('[data-show="' + key + '"]').forEach((el) => { el.hidden = !on; });
        const attempt = document.getElementById('remarks_attempt');
        const remarks = document.getElementById('remarks');

        function update() {
            const connected = value('call_outcome') === 'CONNECTED';
            show('connected', connected);
            show('not-connected', !connected);
            let reasons = false, remarksOn = true, label = 'additional';
            if (flow === 'rating') {
                const r = value('rating');
                show('rating-excellent', r === 'EXCELLENT');
                reasons = r === 'POOR' || r === 'UNACCEPTABLE';
                remarksOn = r !== '' && r !== 'EXCELLENT';
            } else if (flow === 'reasons') {
                reasons = true;
            } else if (flow === 'delivery') {
                const s = value('satisfaction');
                show('sat-high', s === 'VERY_SATISFIED' || s === 'SATISFIED');
                reasons = s === 'DISSATISFIED' || s === 'VERY_DISSATISFIED';
                remarksOn = s !== '';
                label = reasons ? 'delivery' : 'additional';
                const n = value('nps_score');
                document.getElementById('npsGroup').textContent = n === '' ? '' : (n <= 6 ? 'Detractor' : (n <= 8 ? 'Passive' : 'Promoter'));
            }
            show('reasons', reasons);
            show('remarks', remarksOn);
            form.querySelectorAll('[data-label]').forEach((el) => { el.hidden = el.dataset.label !== label; });
        }

        form.addEventListener('change', update);
        form.addEventListener('submit', function () {
            // a call that did not reach the customer sends only its note; hidden answers are not sent
            if (value('call_outcome') !== 'CONNECTED') {
                remarks.value = attempt.value;
                form.querySelectorAll('[data-show="connected"] input').forEach((el) => { el.disabled = true; });
            } else {
                form.querySelectorAll('[data-show]').forEach((block) => {
                    if (block.hidden) { block.querySelectorAll('input, textarea').forEach((el) => { if (el !== remarks) { el.disabled = true; } }); }
                });
            }
        });
        update();
    });
</script>
@endpush
