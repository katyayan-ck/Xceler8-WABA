@extends(backpack_view('blank'))

@section('title', $title)

{{--
    WABA → Campaigns → one campaign. Draft: map the template variables to the contact columns, set the header media,
    send a test, launch now or schedule. Afterwards: progress, delivery counts (sent / delivered / read from the webhook),
    the contacts with their status, the CSV report, cancel. Refreshes itself every 15 s while scheduled / running.
--}}
@section('content')
@php
    $t = $campaign->template;
    $columns = (array) $campaign->columns;
    $map = (array) $campaign->variable_map;
    $choices = ['name' => 'Contact name', 'phone' => 'Phone number', 'static' => 'Fixed text (same for all)'];
    foreach ($columns as $c) {
        $choices['column:'.$c] = 'Column: '.$c;
    }
    $choiceOf = function (string $key) use ($map) {
        $e = $map[$key] ?? [];
        return ($e['source'] ?? null) === 'column' ? 'column:'.$e['value'] : ($e['source'] ?? '');
    };
    $live = in_array($campaign->status, ['SCHEDULED', 'RUNNING'], true);
@endphp
<div class="container-xl">
    <x-ui.page-header :title="$campaign->name" pretitle="WhatsApp · Campaigns" :pretitle-url="route('waba.campaigns.index')">
        <a href="{{ route('waba.campaigns.index') }}" class="btn btn-sm btn-outline-secondary"><i class="la la-arrow-left me-1"></i>Back</a>
        <a href="{{ route('waba.campaigns.report', $campaign->code) }}" class="btn btn-sm btn-outline-secondary"><i class="la la-download me-1"></i>Report (CSV)</a>
        @php $unconfirmed = \App\Models\Waba\WabaCampaignRecipient::query()->where('campaign_code', $campaign->code)->where('status', 'UNCONFIRMED')->count(); @endphp
        @if ($unconfirmed > 0)
            <form method="POST" action="{{ route('waba.campaigns.requeue', $campaign->code) }}" class="waba-inline-form"
                  onsubmit="return confirm('{{ $unconfirmed }} contact(s) timed out and got no delivery report. Send them again? Only contacts older than {{ (int) config('waba.reconcile_minutes', 15) }} minutes are re-queued.')">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-warning" title="Sends that timed out: WhatsApp's delivery report confirms them automatically; re-send only when none came"><i class="la la-redo me-1"></i>Re-send {{ $unconfirmed }} unconfirmed</button>
            </form>
        @endif
        @if ($campaign->canCancel())
            <form method="POST" action="{{ route('waba.campaigns.cancel', $campaign->code) }}" class="waba-inline-form" onsubmit="return confirm('Stop this campaign? Messages already sent are not recalled.')">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-warning"><i class="la la-stop-circle me-1"></i>Cancel campaign</button>
            </form>
        @elseif (! $live)
            <form method="POST" action="{{ route('waba.campaigns.destroy', $campaign->code) }}" class="waba-inline-form" onsubmit="return confirm('Delete this campaign and its contact list?')">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="la la-trash-alt me-1"></i>Delete</button>
            </form>
        @endif
    </x-ui.page-header>
    @include('admin.waba._partials.errors')

    {{-- status + counts --}}
    <div class="card mb-3">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
                <span class="badge bg-{{ $campaign->statusTone() }} text-{{ $campaign->statusTone() }}-fg fs-5">{{ $campaign->status }}</span>
                <span class="text-body-secondary">
                    {{ $campaign->purposeLabel() ?? 'Purpose not set' }} · {{ $campaign->account?->label() }} · template <span class="waba-mono">{{ $t?->name }}</span> ({{ $t?->language }})
                    · {{ $campaign->contact_source === 'EXCEL' ? 'Excel upload' : 'pasted list' }}
                </span>
                <span class="ms-auto small text-body-secondary">
                    @if ($campaign->status === 'SCHEDULED') Starts {{ site_datetime($campaign->scheduled_at, '—') }} {{ config('app.timezone') }} ({{ $campaign->scheduled_at?->diffForHumans() }})
                    @elseif ($campaign->started_at) Started {{ site_datetime($campaign->started_at) }}@if ($campaign->completed_at) · ended {{ site_datetime($campaign->completed_at) }}@endif
                    @endif
                </span>
            </div>
            @if ($campaign->last_error)
                <div class="alert alert-danger py-2">{{ $campaign->last_error }}</div>
            @endif
            <div class="row g-2 text-center">
                @foreach ([['Contacts', $campaign->total_count, ''], ['Sent', $campaign->sent_count, 'text-primary'], ['Delivered', $campaign->delivered_count, 'text-teal'],
                           ['Read', $campaign->read_count, 'text-success'], ['Replied', $campaign->replied_count, 'text-indigo'], ['Failed', $campaign->failed_count, 'text-danger'], ['Skipped (opted out)', $campaign->skipped_count, 'text-warning']] as [$label, $n, $tone])
                    <div class="col-6 col-md waba-stat">
                        <div class="h1 {{ $tone }}">{{ number_format($n) }}</div>
                        <div class="small text-body-secondary">{{ $label }}
                            @if ($campaign->total_count && in_array($label, ['Delivered', 'Read', 'Replied'], true) && $campaign->sent_count)
                                · {{ round($n * 100 / $campaign->sent_count) }}%
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
            @if ($campaign->status !== 'DRAFT')
                <progress class="waba-progress mt-3" max="100" value="{{ $campaign->progress() }}" aria-label="{{ $campaign->progress() }}% sent"></progress>
            @endif
            @if ($campaign->invalid_count)
                <div class="small text-body-secondary mt-2">{{ number_format($campaign->invalid_count) }} row(s) were left out at upload (invalid number or duplicate).</div>
            @endif
        </div>
    </div>

    <div class="row row-cards">
        <div class="col-lg-7">
            {{-- variable mapping + header media --}}
            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">Message setup</h3></div>
                @if ($campaign->isEditable())
                    <form method="POST" action="{{ route('waba.campaigns.setup', $campaign->code) }}" enctype="multipart/form-data">
                        @csrf @method('PUT')
                        <div class="card-body">
                            @if ($placeholders === [])
                                <p class="text-body-secondary mb-0">The template has no variables: every contact gets the same text.</p>
                            @else
                                <div class="table-responsive">
                                    <table class="table table-sm table-vcenter mb-0">
                                        <thead><tr><th>Variable</th><th>Value from</th><th>Text</th><th>If empty, use</th></tr></thead>
                                        <tbody>
                                            @foreach ($placeholders as $p)
                                                @php $key = $p['key']; $fk = str_replace('.', ':', $key); $entry = $map[$key] ?? []; @endphp
                                                <tr data-waba-map>
                                                    <td class="text-nowrap fw-semibold">{{ $p['label'] }}
                                                        @if ($p['example'])<div class="small text-body-secondary fw-normal">e.g. {{ $p['example'] }}</div>@endif</td>
                                                    <td class="waba-min-col">
                                                        <x-ui.select :name="'map['.$fk.'][choice]'" :id="'wabaMap'.$loop->index" :options="$choices" :selected="old('map.'.$fk.'.choice', $choiceOf($key))" data-waba-choice />
                                                        @error('map.'.$key)<div class="text-danger small">{{ $message }}</div>@enderror
                                                    </td>
                                                    <td><input type="text" class="form-control form-control-sm" name="map[{{ $fk }}][text]" maxlength="1000" data-waba-text
                                                               value="{{ old('map.'.$fk.'.text', ($entry['source'] ?? '') === 'static' ? ($entry['value'] ?? '') : '') }}" placeholder="fixed text"></td>
                                                    <td><input type="text" class="form-control form-control-sm" name="map[{{ $fk }}][fallback]" maxlength="255"
                                                               value="{{ old('map.'.$fk.'.fallback', $entry['fallback'] ?? '') }}" placeholder="e.g. Customer"></td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                <small class="form-hint">Columns found in your list: {{ $columns ? implode(', ', $columns) : 'none (only phone / name)' }}.
                                    A contact whose value is empty and has no fallback is not sent (marked failed).</small>
                            @endif

                            @if ($t?->hasMediaHeader())
                                <hr class="my-3">
                                <div class="fw-semibold mb-2">Header {{ strtolower($t->header_type) }} <span class="text-danger">*</span></div>
                                @if ($campaign->header_media_id || $campaign->header_media_url)
                                    <div class="small mb-2"><i class="la la-check-circle text-success me-1"></i>Current:
                                        {{ $campaign->header_media_id ? 'uploaded file '.($campaign->header_media_name ?? '').' (WhatsApp media ID '.$campaign->header_media_id.')' : $campaign->header_media_url }}</div>
                                @endif
                                <div class="row g-2">
                                    <div class="col-md-6">
                                        <x-ui.upload name="header_media_file" :accept="['IMAGE' => '.jpg,.jpeg,.png', 'VIDEO' => '.mp4,.3gp', 'DOCUMENT' => '.pdf'][$t->header_type]" />
                                        @error('header_media_file')<div class="text-danger small">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small" for="header_media_url">…or a public https link</label>
                                        <input type="url" class="form-control form-control-sm" id="header_media_url" name="header_media_url" value="{{ old('header_media_url', $campaign->header_media_url) }}" placeholder="https://…/offer.jpg">
                                        @error('header_media_url')<div class="text-danger small">{{ $message }}</div>@enderror
                                    </div>
                                </div>
                            @endif
                        </div>
                        <div class="card-footer text-end">
                            <button type="submit" class="btn btn-primary btn-sm"><i class="la la-save me-1"></i>Save setup</button>
                        </div>
                    </form>
                @else
                    <div class="card-body">
                        @forelse ($placeholders as $p)
                            @php $e = $map[$p['key']] ?? []; @endphp
                            <div class="mb-1"><strong>{{ $p['label'] }}</strong> ←
                                {{ match ($e['source'] ?? null) { 'column' => 'column '.$e['value'], 'name' => 'contact name', 'phone' => 'phone number', 'static' => '"'.$e['value'].'"', default => '—' } }}
                                @if (! empty($e['fallback']))<span class="text-body-secondary">(fallback "{{ $e['fallback'] }}")</span>@endif
                            </div>
                        @empty
                            <span class="text-body-secondary">No variables.</span>
                        @endforelse
                    </div>
                @endif
            </div>

            {{-- launch --}}
            @if ($campaign->canLaunch())
                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">Launch</h3></div>
                    <div class="card-body">
                        @if ($problems)
                            <div class="alert alert-warning mb-3">
                                <div class="fw-semibold mb-1">Before launching:</div>
                                <ul class="mb-0 ps-3">@foreach ($problems as $p)<li>{{ $p }}</li>@endforeach</ul>
                            </div>
                        @endif
                        <form method="POST" action="{{ route('waba.campaigns.launch', $campaign->code) }}" id="wabaLaunch"
                              onsubmit="return confirm(@js('Send the template to '.number_format($campaign->total_count).' contact(s)? WhatsApp charges per marketing conversation.'))">
                            @csrf
                            <div class="row g-2 align-items-end">
                                <div class="col-md-4">
                                    <label class="form-check">
                                        <input class="form-check-input" type="radio" name="mode" value="now" @checked(old('mode', 'now') === 'now')>
                                        <span class="form-check-label">Send now</span>
                                    </label>
                                    <label class="form-check mb-0">
                                        <input class="form-check-input" type="radio" name="mode" value="schedule" @checked(old('mode', $campaign->status === 'SCHEDULED' ? 'schedule' : '') === 'schedule')>
                                        <span class="form-check-label">Schedule</span>
                                    </label>
                                </div>
                                <div class="col-md-5">
                                    <label class="form-label small" for="xl-scheduled_at">Date &amp; time <span class="text-body-secondary">({{ config('app.timezone') }})</span></label>
                                    <x-ui.date name="scheduled_at" :value="$campaign->scheduled_at" time :min="now()->format('Y-m-d')" />
                                    @error('scheduled_at')<div class="text-danger small">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-3 text-end">
                                    <button type="submit" class="btn btn-success w-100" @disabled($problems !== [])><i class="la la-paper-plane me-1"></i>Launch</button>
                                </div>
                            </div>
                            @error('campaign')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                        </form>
                        <small class="form-hint mt-2 d-block">Sending runs on the queue worker (<code>php artisan queue:work</code>); scheduled campaigns also need the scheduler (<code>php artisan schedule:work</code>).</small>
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-5">
            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title"><i class="la la-whatsapp me-1"></i>Preview <span class="small text-body-secondary fw-normal">first contact</span></h3></div>
                <div class="card-body">
                    @if ($t)
                        @include('admin.waba._partials.bubble', ['template' => $t, 'body' => $preview ?? $t->body_text, 'mediaUrl' => $t->header_type === 'IMAGE' ? $campaign->header_media_url : null])
                    @else
                        <span class="text-danger">The template was deleted.</span>
                    @endif
                </div>
            </div>
            @if (in_array($campaign->status, ['DRAFT', 'SCHEDULED'], true))
                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">Send a test</h3></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('waba.campaigns.test', $campaign->code) }}">
                            @csrf
                            <div class="input-group">
                                <input type="tel" class="form-control @error('test_phone') is-invalid @enderror" name="test_phone" value="{{ old('test_phone') }}" placeholder="98765 43210" required>
                                <button type="submit" class="btn btn-outline-primary"><i class="la la-paper-plane me-1"></i>Send test</button>
                            </div>
                            @error('test_phone')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                            <small class="form-hint">Uses the first contact's values. Not counted in the campaign.</small>
                        </form>
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- contacts --}}
    <div class="card mt-3">
        <div class="card-header">
            <h3 class="card-title">Contacts</h3>
            <form method="GET" class="xl-toolbar ms-auto">
                <x-ui.select name="status" :options="array_combine(\App\Models\Waba\WabaCampaignRecipient::STATUSES, \App\Models\Waba\WabaCampaignRecipient::STATUSES)" :selected="request('status')" placeholder="All statuses" />
                <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Phone or name…">
                <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="la la-filter"></i></button>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-vcenter card-table">
                <thead>
                    <tr>
                        <th>Phone</th>
                        <th>Name</th>
                        @foreach (array_slice($columns, 0, 4) as $c)<th>{{ $c }}</th>@endforeach
                        <th>Status</th>
                        <th>Sent</th>
                        <th>Delivered</th>
                        <th>Read</th>
                        <th>Replied</th>
                        <th>Enquiry</th>
                        <th>Error</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recipients as $r)
                        <tr>
                            <td class="waba-mono">{{ $r->displayPhone() }}</td>
                            <td>{{ $r->name ?? '—' }}</td>
                            @foreach (array_slice($columns, 0, 4) as $c)<td class="small">{{ ((array) $r->data)[$c] ?? '' }}</td>@endforeach
                            <td><span class="badge bg-{{ $r->statusTone() }}-lt">{{ $r->status }}</span></td>
                            <td class="small">{{ site_datetime($r->sent_at, '') }}</td>
                            <td class="small">{{ site_datetime($r->delivered_at, '') }}</td>
                            <td class="small">{{ site_datetime($r->read_at, '') }}</td>
                            <td class="small">{{ site_datetime($r->replied_at, '') }}</td>
                            <td class="small text-nowrap">
                                @if ($r->enquiry_ref)
                                    @if ($url = $r->enquiryUrl())<a href="{{ $url }}">{{ $r->enquiry_ref }}</a>@else{{ $r->enquiry_ref }}@endif
                                    @if ($kind = $kinds[$r->phone] ?? null)<span class="badge {{ $kind === 'FRESH' ? 'bg-green-lt' : 'bg-azure-lt' }}">{{ $kind === 'FRESH' ? 'Fresh' : 'Existing' }}</span>@endif
                                @endif
                            </td>
                            <td class="small text-danger">{{ $r->error_code ? $r->error_code.': ' : '' }}{{ $r->error_message }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ 9 + min(4, count($columns)) }}" class="text-center text-body-secondary py-4">No contacts match.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($recipients->hasPages())
            <div class="card-footer">{{ $recipients->links() }}</div>
        @endif
    </div>
</div>
@endsection

@include('admin.waba._partials.styles')

@push('after_scripts')
<script>
(function () {
    // the "Text" box only matters for "Fixed text"
    document.querySelectorAll('[data-waba-map]').forEach((row) => {
        const select = row.querySelector('[data-waba-choice]');
        const text = row.querySelector('[data-waba-text]');
        const sync = () => { text.disabled = select.value !== 'static'; };
        select.addEventListener('change', sync);
        if (window.jQuery) window.jQuery(select).on('change', sync);
        sync();
    });
    @if ($live)
        // live progress: reload every 15 s unless the user is typing
        setTimeout(function tick() {
            if (document.activeElement && ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName)) return setTimeout(tick, 15000);
            window.location.reload();
        }, 15000);
    @endif
})();
</script>
@endpush
