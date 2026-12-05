@props(['name', 'value' => null, 'time' => false, 'clock' => false, 'range' => false, 'id' => null, 'min' => null, 'max' => null, 'required' => false, 'placeholder' => null])
{{--
    Site-format date / date-time picker (the project UI rules, DEC-066). Shows `display.date_format` (+ time);
    submits ISO: Y-m-d, or Y-m-d H:i with :time="true". Enhanced by public/js/xl-ui.js (flatpickr).
    <x-ui.date name="deadline" :value="$task->deadline" time />
    `range`: one picker for a date range; submits "Y-m-d to Y-m-d" (DEC-123).
    <x-ui.date name="period" range />
--}}
@php
    $iso = $range ? $value : null;
    if ($value && ! $range) {
        try {
            $iso = \Illuminate\Support\Carbon::parse($value)->format($clock ? 'H:i' : ($time ? 'Y-m-d H:i' : 'Y-m-d'));
        } catch (\Throwable) {
            $iso = null;
        }
    }
    $id ??= 'xl-'.str_replace(['[', ']', '.'], '-', $name);
@endphp
<input type="text" name="{{ $name }}" id="{{ $id }}" value="{{ old(str_replace(['[', ']'], ['.', ''], $name), $iso) }}"
       data-xl-date="{{ $range ? 'range' : ($clock ? 'time' : ($time ? 'datetime' : 'date')) }}" autocomplete="off"
       @if ($min) data-min="{{ $min }}" @endif @if ($max) data-max="{{ $max }}" @endif
       @if ($placeholder) placeholder="{{ $placeholder }}" @endif
       @required($required)
       {{ $attributes->merge(['class' => 'form-control']) }}>
