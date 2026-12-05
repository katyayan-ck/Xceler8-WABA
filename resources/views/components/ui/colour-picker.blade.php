{{--
    Colour hex field (DEC-205): a colour picker beside a "#RRGGBB" text box — the text box is the submitted value, the two
    stay in step (xl-ui.js, delegated). Blank = no stored hex: lists then show the closest colour of `guess-from` (the
    colour name), which is what the picker starts at.

    <x-ui.colour-picker name="color_hex" id="color_hex" :value="old('color_hex', $variant->color_hex)" :guess-from="$variant->color" label="Colour Hex" />
--}}
@props(['name', 'id' => null, 'value' => null, 'guessFrom' => null, 'label' => null])
@php
    $id ??= $name;
    $stored = \App\Services\Vehicle\ColourHexService::normalise($value);
    $start = $stored ?? (filled($guessFrom) ? app(\App\Services\Vehicle\ColourHexService::class)->guess((string) $guessFrom)['hex'] : \App\Services\Vehicle\ColourHexService::FALLBACK);
@endphp
@if ($label)
    <label for="{{ $id }}">{{ $label }}</label>
@endif
<div class="input-group" data-xl-colour-picker>
    <label class="visually-hidden" for="{{ $id }}-picker">{{ $label ?? 'Colour' }} picker</label>
    <input type="color" id="{{ $id }}-picker" class="form-control form-control-color flex-grow-0" value="{{ strtolower($start) }}" data-xl-colour-pick>
    <input type="text" id="{{ $id }}" name="{{ $name }}" {{ $attributes->merge(['class' => 'form-control text-uppercase font-monospace']) }}
           value="{{ $stored ?? $value }}" maxlength="7" placeholder="#RRGGBB" pattern="#?[0-9A-Fa-f]{3}([0-9A-Fa-f]{3})?" data-xl-colour-text>
</div>
<small class="text-body-secondary">Blank: lists show the closest colour of the colour name{{ $stored === null && filled($guessFrom) ? ' (the picker shows it)' : '' }}.</small>
