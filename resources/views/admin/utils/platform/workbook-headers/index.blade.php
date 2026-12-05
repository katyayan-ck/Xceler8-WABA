{{-- Utilities → Workbook headers (DEC-212): the column registry of the import / export sheets (FRS 05). Open with
     utl.settings.vw; editing needs utl.settings.mg. The field code is the importer's key and never changes. --}}
@extends(backpack_view('blank'))

@section('content')
<x-ui.page-header :title="$title" pretitle="Utilities" />

<div class="card mb-3">
    <div class="card-body">
        <p class="text-body-secondary small mb-3">
            Each sheet the system imports or exports maps its columns by a fixed <strong>field code</strong>. The
            <strong>column title</strong> is written on export; an import accepts the title or any of the <strong>other accepted
            titles</strong> (case, dots, dashes, extra spaces and a trailing <code>*</code> do not matter), and finds the header row even
            below blank or title rows. When the owner's file renames a column, add the new name here — no code change. A title may
            name only one column of a sheet; a required column cannot be switched off.
        </p>
        @if ($codeSheet)
            <div class="alert alert-info small mb-3">
                This sheet's columns are set by its import (users workbook, accessories, power sheet or a foundation master,
                DEC-215): the column title stays as the import writes it, and "Type", "Required" and "Order" are not used.
                Add the owner's other names for a column under <strong>Other accepted titles</strong>.
            </div>
        @endif
        <form method="GET" action="{{ route('utils.workbook-headers.index') }}" class="d-flex flex-wrap align-items-end gap-2">
            <div>
                <label for="hdrSheet" class="form-label">Sheet</label>
                <select id="hdrSheet" name="sheet" class="form-select" data-xl="off" onchange="this.form.submit()">
                    @foreach ($sheets as $code)<option value="{{ $code }}" @selected($code === $sheet)>{{ $code }}</option>@endforeach
                </select>
            </div>
            <noscript><button type="submit" class="btn btn-outline-primary">Show</button></noscript>
            <span class="badge text-bg-primary mb-2">{{ $rows->count() }} columns</span>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-body">
        @if ($errors->any())
            <div class="alert alert-danger small">{{ $errors->first() }}</div>
        @endif
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle mb-0" data-xl="off">
                <thead>
                    <tr>
                        <th scope="col">Order</th>
                        <th scope="col">Field code</th>
                        <th scope="col">Column title</th>
                        <th scope="col">Other accepted titles (one per line or comma)</th>
                        <th scope="col">Type</th>
                        <th scope="col">Required</th>
                        <th scope="col">Active</th>
                        @if ($canManage)<th scope="col"><span class="visually-hidden">Actions</span></th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        @php $f = 'hdr-'.$row->id; @endphp
                        <tr class="{{ $row->is_active ? '' : 'text-body-secondary' }}">
                            <td>
                                <label for="{{ $f }}-order" class="visually-hidden">Order of {{ $row->field_code }}</label>
                                <input type="number" min="0" id="{{ $f }}-order" name="sort_order" form="{{ $f }}" class="form-control form-control-sm xl-input-narrow" value="{{ $row->sort_order }}" @disabled(! $canManage)>
                            </td>
                            <td class="font-monospace small">{{ $row->field_code }}</td>
                            <td>
                                <label for="{{ $f }}-label" class="visually-hidden">Column title of {{ $row->field_code }}</label>
                                <input type="text" id="{{ $f }}-label" name="label" form="{{ $f }}" class="form-control form-control-sm" maxlength="191" required value="{{ $row->label }}" @readonly($codeSheet) @disabled(! $canManage)>
                            </td>
                            <td>
                                <label for="{{ $f }}-aliases" class="visually-hidden">Other accepted titles of {{ $row->field_code }}</label>
                                <textarea id="{{ $f }}-aliases" name="aliases" form="{{ $f }}" rows="1" class="form-control form-control-sm" @disabled(! $canManage)>{{ implode("\n", (array) $row->aliases) }}</textarea>
                            </td>
                            <td>
                                <label for="{{ $f }}-type" class="visually-hidden">Type of {{ $row->field_code }}</label>
                                <select id="{{ $f }}-type" name="data_type" form="{{ $f }}" class="form-select form-select-sm" data-xl="off" @disabled(! $canManage)>
                                    <option value=""></option>
                                    @foreach ($dataTypes as $type)<option value="{{ $type }}" @selected($row->data_type === $type)>{{ $type }}</option>@endforeach
                                </select>
                            </td>
                            <td class="text-center">
                                <input type="checkbox" class="form-check-input" id="{{ $f }}-req" name="is_required" value="1" form="{{ $f }}" @checked($row->is_required) @disabled(! $canManage)>
                                <label for="{{ $f }}-req" class="visually-hidden">Required</label>
                            </td>
                            <td class="text-center">
                                <input type="checkbox" class="form-check-input" id="{{ $f }}-act" name="is_active" value="1" form="{{ $f }}" @checked($row->is_active) @disabled(! $canManage)>
                                <label for="{{ $f }}-act" class="visually-hidden">Active</label>
                            </td>
                            @if ($canManage)
                                <td>
                                    <form method="POST" action="{{ route('utils.workbook-headers.update', $row->id) }}" id="{{ $f }}" class="xl-row-actions">
                                        @csrf
                                        @method('PUT')
                                        <x-ui.row-action action="save" type="submit" tip="Save this column" />
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
