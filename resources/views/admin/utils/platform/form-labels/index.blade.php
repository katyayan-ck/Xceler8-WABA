{{-- Utilities → Form labels (DEC-212): the field labels of each area with the text that replaces them on screens, forms
     and validation messages. Open with utl.settings.vw; saving needs utl.settings.mg. Blank = the built-in text. --}}
@extends(backpack_view('blank'))

@section('content')
<x-ui.page-header :title="$title" pretitle="Utilities" />

<div class="card mb-3">
    <div class="card-body">
        <p class="text-body-secondary small mb-3">
            Each area's fields have a built-in label. Type a new text to show it instead — on the area's screens, forms and in
            validation messages — or clear it to go back to the built-in label. Only changed labels are saved.
        </p>
        <form method="GET" action="{{ route('utils.form-labels.index') }}" class="d-flex flex-wrap align-items-end gap-2">
            <div>
                <label for="lblArea" class="form-label">Area</label>
                <select id="lblArea" name="area" class="form-select" data-xl="off" onchange="this.form.submit()">
                    @foreach ($areas as $area => $n)<option value="{{ $area }}" @selected($area === $group)>{{ ucfirst($area) }} ({{ $n }})</option>@endforeach
                </select>
            </div>
            <noscript><button type="submit" class="btn btn-outline-primary">Show</button></noscript>
            <label for="lblFilter" class="visually-hidden">Filter labels</label>
            <input type="search" id="lblFilter" class="form-control xl-toolbar-search" placeholder="Filter: field or label" autocomplete="off">
            <span class="badge text-bg-primary mb-2" id="lblCount">{{ count($rows) }} labels · {{ count($overrides) }} changed</span>
        </form>
    </div>
</div>

@if ($group)
<form method="POST" action="{{ route('utils.form-labels.save', $group) }}">
    @csrf
    <div class="card">
        <div class="card-body">
            @if ($errors->any())
                <div class="alert alert-danger small">{{ $errors->first() }}</div>
            @endif
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0" data-xl="off">
                    <thead>
                        <tr>
                            <th scope="col">Field</th>
                            <th scope="col">Built-in label</th>
                            <th scope="col">Label shown (blank = built-in)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $key => $text)
                            @php $id = 'lbl-'.md5($key); @endphp
                            <tr class="xl-lbl-row" data-search="{{ strtolower($key.' '.$text.' '.($overrides[$key] ?? '')) }}">
                                <td class="font-monospace small">{{ \Illuminate\Support\Str::after($key, 'fields.') }}</td>
                                <td class="small text-body-secondary">{{ $text }}</td>
                                <td>
                                    <label for="{{ $id }}" class="visually-hidden">Label of {{ $key }}</label>
                                    <input type="text" id="{{ $id }}" name="labels[{{ str_replace('.', '__', $key) }}]" maxlength="255"
                                           class="form-control form-control-sm{{ isset($overrides[$key]) ? ' border-primary' : '' }}"
                                           value="{{ $overrides[$key] ?? '' }}" placeholder="{{ $text }}" @disabled(! $canManage)>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @if ($canManage)
            <div class="card-footer d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="la la-save me-1" aria-hidden="true"></i>Save labels</button>
            </div>
        @endif
    </div>
</form>
@endif
@endsection

@push('after_scripts')
<script>
(function () {
    const rows = Array.from(document.querySelectorAll('.xl-lbl-row'));
    const filter = document.getElementById('lblFilter');
    if (!filter) return;
    filter.addEventListener('input', () => {
        const q = filter.value.trim().toLowerCase();
        rows.forEach((row) => row.classList.toggle('d-none', q !== '' && !row.dataset.search.includes(q)));
    });
    filter.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
})();
</script>
@endpush
