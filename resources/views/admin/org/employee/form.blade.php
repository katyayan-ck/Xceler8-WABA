{{-- Users Info → Employee (DEC-213): create / edit one employee. Every field comes from EmployeeService::formSchema()
     (the one field definition, DEC-050) — no label, choice list or rule is typed here. A change of the Job placement is
     recorded in the employee journey with the reason and date below. --}}
@extends(backpack_view('blank'))

@php
    $isEdit = $employee !== null;
    $value = function (string $name) use ($employee) {
        $v = old($name, $employee?->getAttribute($name));
        return $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v;
    };
@endphp

@section('content')
<x-ui.page-header :title="$title" pretitle="Users Info · Employee" :pretitle-url="route('org.employee.index')">
    <a href="{{ route('org.employee.index') }}" class="btn btn-outline-secondary"><i class="la la-arrow-left me-1" aria-hidden="true"></i>Back to the list</a>
</x-ui.page-header>

@if ($errors->any())
    <div class="alert alert-danger">{{ __('Please correct the highlighted fields.') }} {{ $errors->first() }}</div>
@endif

<form method="POST" action="{{ $isEdit ? route('org.employee.update', $employee->id) : route('org.employee.store') }}">
    @csrf
    @if ($isEdit) @method('PUT') @endif

    @foreach ($sections as $sectionTitle => $fields)
        <div class="card mb-3">
            <div class="card-header"><h3 class="card-title mb-0">{{ $sectionTitle }}</h3></div>
            <div class="card-body row g-3">
                @foreach ($fields as $name => $field)
                    @php
                        $id = 'emp-'.$name;
                        $locked = $isEdit && $field['immutable'];
                    @endphp
                    <div class="col-12 col-md-6 col-xl-4">
                        @if ($field['kind'] === 'flag')
                            <div class="form-check mt-4">
                                <input type="checkbox" class="form-check-input" id="{{ $id }}" name="{{ $name }}" value="1" @checked((bool) $value($name)) @disabled($locked)>
                                <label class="form-check-label" for="{{ $id }}">{{ $field['label'] }}</label>
                            </div>
                        @else
                            <label for="{{ $id }}" class="form-label">{{ $field['label'] }}@if ($field['required']) <span class="text-danger">*</span>@endif</label>
                            @if ($name === 'person_code' && ! $isEdit)
                                <x-ui.select name="person_code" :id="$id" :source="route('org.employee.persons')" required placeholder="Search a person by name or code" />
                                <div class="form-text">A person without an employee record (add new people on the Person screen).</div>
                            @elseif ($name === 'person_code')
                                <input type="text" id="{{ $id }}" class="form-control" readonly
                                       value="{{ trim(($employee->person?->first_name ?? '').' '.($employee->person?->last_name ?? '')) }} ({{ $employee->person_code }})">
                            @elseif ($locked)
                                <input type="text" id="{{ $id }}" class="form-control" readonly value="{{ $value($name) }}">
                            @elseif ($field['kind'] === 'date')
                                <x-ui.date :name="$name" :id="$id" :value="$value($name)" :required="$field['required']" />
                            @elseif (isset($options[$name]) || $field['kind'] === 'choice')
                                @php $opts = $options[$name] ?? array_combine($field['options'], array_map(fn ($o) => ucwords(str_replace('_', ' ', $o)), $field['options'])); @endphp
                                <x-ui.select :name="$name" :id="$id" :options="$opts" :selected="[(string) $value($name)]" :required="$field['required']" placeholder="—" />
                            @elseif ($field['kind'] === 'number')
                                <input type="number" id="{{ $id }}" name="{{ $name }}" class="form-control" value="{{ $value($name) }}" @required($field['required'])>
                            @else
                                <input type="text" id="{{ $id }}" name="{{ $name }}" class="form-control" value="{{ $value($name) }}" @required($field['required'])
                                       @if ($name === 'code' && ! $isEdit) placeholder="{{ $nextCode }} (blank = next free code)" @endif>
                            @endif
                            @if ($field['format'] !== '' && ! in_array($field['kind'], ['choice', 'reference', 'date'], true) && ! $locked)
                                <div class="form-text">{{ $field['format'] }}</div>
                            @endif
                        @endif
                        @error($name)<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach

    @if ($isEdit)
        <div class="card mb-3">
            <div class="card-header"><h3 class="card-title mb-0">Placement change (journey)</h3></div>
            <div class="card-body row g-3">
                <p class="text-body-secondary small mb-0 col-12">Used only when a Job placement field changes
                    ({{ implode(', ', array_map(fn ($f) => $sections['Job'][$f]['label'] ?? $f, $journeyFields)) }}): the change is
                    recorded in the employee's journey from the date below.</p>
                <div class="col-12 col-md-4">
                    <label for="emp-change_reason" class="form-label">{{ __('org.fields.change_reason') }}</label>
                    <x-ui.select name="change_reason" id="emp-change_reason" :options="array_combine($changeReasons, array_map(fn ($r) => ucwords(str_replace('_', ' ', $r)), $changeReasons))" :selected="[old('change_reason', 'other')]" />
                    @error('change_reason')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                </div>
                <div class="col-12 col-md-4">
                    <label for="emp-effective_date" class="form-label">{{ __('org.fields.effective_date') }}</label>
                    <x-ui.date name="effective_date" id="emp-effective_date" :value="old('effective_date', now()->format('Y-m-d'))" />
                    @error('effective_date')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                </div>
                <div class="col-12 col-md-4">
                    <label for="emp-remarks" class="form-label">{{ __('org.fields.remarks') }}</label>
                    <input type="text" id="emp-remarks" name="remarks" class="form-control" maxlength="1000" value="{{ old('remarks') }}">
                </div>
            </div>
        </div>
    @endif

    <div class="d-flex gap-2 mb-4">
        <button type="submit" class="btn btn-primary"><i class="la la-save me-1" aria-hidden="true"></i>{{ $isEdit ? 'Save employee' : 'Create employee' }}</button>
        <a href="{{ route('org.employee.index') }}" class="btn btn-outline-secondary">Cancel</a>
    </div>
</form>
@endsection
