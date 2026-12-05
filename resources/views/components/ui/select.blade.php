@props(['name', 'options' => [], 'selected' => [], 'multiple' => false, 'placeholder' => null, 'required' => false, 'id' => null, 'source' => null])
{{--
    Select2 select (the project UI rules, DEC-066): searchable, clearable, chips for multiple. Never a list box.
    <x-ui.select name="assignees[]" :options="$team" :selected="$ids" multiple placeholder="Pick people" />
    `source` = URL returning Select2 JSON ({results: [{id, text}]}) for large lists.
    Options built by the page (data-* on each option, filled by script): pass them as the inner content instead of
    :options — <x-ui.select name="accessories[]" id="accessories" multiple>@foreach … <option …> @endforeach</x-ui.select>
--}}
@php
    $id ??= 'xl-'.str_replace(['[', ']', '.'], ['-', '', '-'], $name);
    $selected = collect(old(str_replace('[]', '', $name), (array) $selected))->map(fn ($v) => (string) $v)->all();
@endphp
<select name="{{ $name }}" id="{{ $id }}" data-xl="select2" @if ($multiple) multiple @endif @required($required)
        @if ($placeholder) data-placeholder="{{ $placeholder }}" @endif @if ($source) data-xl-source="{{ $source }}" @endif
        {{ $attributes->merge(['class' => 'form-select']) }}>
    @if ($slot->isNotEmpty())
        {{ $slot }}
    @else
        @unless ($multiple)
            <option value=""></option>
        @endunless
        @foreach ($options as $value => $label)
            <option value="{{ $value }}" @selected(in_array((string) $value, $selected, true))>{{ $label }}</option>
        @endforeach
    @endif
</select>
