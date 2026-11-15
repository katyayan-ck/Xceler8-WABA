@extends(backpack_view('blank'))

@section('title', $title)

{{-- Read-only view of one enquiry row on the WABA edition's demo screens (owner 16-11): the main app's view-page cards. --}}
@section('content')
<div class="container-fluid">
    <x-ui.page-header :title="$title" :pretitle="'Sales · Enquiries · '.$listTitle" :pretitle-url="$listUrl">
        <a href="{{ $listUrl }}" class="btn btn-secondary btn-sm"><i class="la la-arrow-left me-1"></i>Back</a>
        <button type="button" class="btn btn-success btn-sm js-waba-send" data-key="{{ $row['key'] }}" data-name="{{ $row['name'] ?? '' }}"
            data-mobile="{{ $row['mobile'] ?? '' }}" data-segment="{{ $row['segment_name'] ?? ($row['campaign_segment'] ?? '') }}" data-list="{{ $row['list_type'] }}">
            <i class="la la-whatsapp me-1"></i>Send WhatsApp
        </button>
    </x-ui.page-header>

    @if ($row['is_demo'])
        <div class="alert alert-info py-2">Demo data: this enquiry is fictional (resources/demo/enquiries.json).</div>
    @endif

    <div class="row row-cards">
        @foreach ($sections as $heading => $fields)
            <div class="col-12 col-lg-6">
                <div class="card">
                    <div class="card-header"><h3 class="card-title mb-0 fw-bold">{{ $heading }}</h3></div>
                    <div class="card-body">
                        <div class="row g-2">
                            @foreach ($fields as $field => $label)
                                <div class="col-6 col-md-4">
                                    <div class="form-label fw-bold mb-0 small">{{ $label }}</div>
                                    <div class="text-body-secondary">{{ ($row[$field] ?? '') !== '' ? $row[$field] : '—' }}</div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>
@endsection

@push('after_scripts')
<script>
    document.querySelector('.js-waba-send')?.addEventListener('click', e => {
        const b = e.currentTarget;
        const detail = { key: b.dataset.key, name: b.dataset.name, mobile: b.dataset.mobile, segment: b.dataset.segment, list: b.dataset.list };
        if (window.dispatchEvent(new CustomEvent('waba:send', { detail, cancelable: true }))) {
            XL.notify(`WhatsApp integration point: "waba:send" for ${detail.name || detail.key} (${detail.mobile}). No listener is connected yet.`, 'info');
        }
    });
</script>
@endpush
