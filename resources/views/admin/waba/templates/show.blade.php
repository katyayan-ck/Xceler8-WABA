@extends(backpack_view('blank'))

@section('title', $title)

{{-- WABA → Templates: one template — status, content, WhatsApp preview, its variables; edit / submit / delete. --}}
@section('content')
@php
    $vars = $placeholders;
    $highlight = fn (string $text) => preg_replace('/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/', '<span class="waba-var">{{$1}}</span>', e($text));
@endphp
<div class="container-xl">
    <x-ui.page-header :title="$template->name" pretitle="WhatsApp · Templates" :pretitle-url="route('waba.templates.index')">
        <a href="{{ route('waba.templates.index') }}" class="btn btn-sm btn-outline-secondary"><i class="la la-arrow-left me-1"></i>Back</a>
        @if ($template->isEditable())
            <a href="{{ route('waba.templates.edit', $template->code) }}" class="btn btn-sm btn-outline-primary"><i class="la la-pen me-1"></i>Edit</a>
            <form method="POST" action="{{ route('waba.templates.submit', $template->code) }}" class="waba-inline-form">
                @csrf
                <button type="submit" class="btn btn-sm btn-primary"><i class="la la-paper-plane me-1"></i>Submit to Meta</button>
            </form>
        @elseif ($template->status === 'APPROVED' && auth(backpack_guard_name())->user()?->can('waba.wcam.mg'))
            <a href="{{ route('waba.campaigns.create', ['template' => $template->code]) }}" class="btn btn-sm btn-primary"><i class="la la-bullhorn me-1"></i>Use in a campaign</a>
        @endif
        <form method="POST" action="{{ route('waba.templates.sync') }}" class="waba-inline-form">
            @csrf
            <input type="hidden" name="account" value="{{ $template->account_code }}">
            <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="la la-sync me-1"></i>Refresh status</button>
        </form>
    </x-ui.page-header>
    @include('admin.waba._partials.errors')

    <div class="row row-cards">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Status</dt>
                        <dd class="col-sm-8">
                            <span class="badge bg-{{ $template->statusTone() }}-lt">{{ $template->status }}</span>
                            @if ($template->rejection_reason)<div class="text-danger small mt-1">{{ $template->rejection_reason }}</div>@endif
                        </dd>
                        <dt class="col-sm-4">WABA account</dt><dd class="col-sm-8">{{ $template->account?->label() ?? '—' }}</dd>
                        <dt class="col-sm-4">Language</dt><dd class="col-sm-8">{{ config('waba.languages.'.$template->language, $template->language) }} <span class="text-body-secondary">({{ $template->language }})</span></dd>
                        <dt class="col-sm-4">Category</dt><dd class="col-sm-8">{{ ucfirst(strtolower($template->category)) }}</dd>
                        <dt class="col-sm-4">Meta template ID</dt><dd class="col-sm-8 waba-mono">{{ $template->meta_template_id ?? 'not submitted' }}</dd>
                        <dt class="col-sm-4">Submitted</dt><dd class="col-sm-8">{{ site_datetime($template->submitted_at, '—') }}</dd>
                        <dt class="col-sm-4">Last synced</dt><dd class="col-sm-8">{{ site_datetime($template->synced_at, '—') }}</dd>
                        <dt class="col-sm-4">Header</dt>
                        <dd class="col-sm-8">
                            @if ($template->header_type === 'TEXT') {!! $highlight((string) $template->header_text) !!}
                                @if ($template->header_example)<span class="text-body-secondary small">(e.g. {{ $template->header_example }})</span>@endif
                            @elseif ($template->hasMediaHeader()) {{ ucfirst(strtolower($template->header_type)) }}
                                @if ($mediaUrl) · <a href="{{ $mediaUrl }}" target="_blank" rel="noopener">sample</a>@endif
                            @else — @endif
                        </dd>
                        <dt class="col-sm-4">Body</dt><dd class="col-sm-8"><div class="waba-bubble-body">{!! $highlight($template->body_text) !!}</div></dd>
                        <dt class="col-sm-4">Footer</dt><dd class="col-sm-8">{{ $template->footer_text ?? '—' }}</dd>
                        <dt class="col-sm-4">Buttons</dt>
                        <dd class="col-sm-8">
                            @forelse ((array) $template->buttons as $b)
                                <div><span class="badge bg-secondary-lt">{{ str_replace('_', ' ', $b['type'] ?? '') }}</span> {{ $b['text'] ?? '' }}
                                    <span class="text-body-secondary small">{{ $b['url'] ?? $b['phone_number'] ?? '' }}</span></div>
                            @empty — @endforelse
                        </dd>
                    </dl>
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-header"><h3 class="card-title">Variables a campaign fills</h3></div>
                <div class="table-responsive">
                    <table class="table table-sm card-table">
                        <thead><tr><th>Variable</th><th>Example</th></tr></thead>
                        <tbody>
                            @forelse ($vars as $v)
                                <tr><td>{{ $v['label'] }}</td><td>{{ $v['example'] ?? '—' }}</td></tr>
                            @empty
                                <tr><td colspan="2" class="text-body-secondary">None: every contact gets the same text.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h3 class="card-title"><i class="la la-whatsapp me-1"></i>Preview</h3></div>
                <div class="card-body">
                    @include('admin.waba._partials.bubble', ['template' => $template, 'body' => $template->body_text, 'mediaUrl' => $mediaUrl])
                </div>
            </div>
            <form method="POST" action="{{ route('waba.templates.destroy', $template->code) }}" class="mt-3 text-end"
                  onsubmit="return confirm(@js('Delete the template '.$template->name.' ('.$template->language.') here and at Meta? Meta blocks the name for 30 days.'))">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="la la-trash-alt me-1"></i>Delete template</button>
            </form>
        </div>
    </div>
</div>
@endsection

@include('admin.waba._partials.styles')
