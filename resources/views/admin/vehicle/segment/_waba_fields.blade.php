{{-- DEC-270: the WhatsApp phone number id each CRM team of this segment sends from (letters and digits, max 15; blank = not set). --}}
<div class="col-md-12 mt-2 mb-1">
    <div class="form-label fw-bold">WhatsApp number IDs</div>
    <small class="text-muted">The WhatsApp Business phone number ID each team of this segment sends from. Leave blank if the team has none.</small>
</div>
@foreach (['sales_waba_id', 'service_waba_id', 'insurance_waba_id'] as $wabaField)
    <div class="col-md-4 mb-3">
        <label for="f-{{ $wabaField }}">{{ __('vehicle.fields.'.$wabaField) }}</label>
        <input id="f-{{ $wabaField }}" type="text" name="{{ $wabaField }}" class="form-control @error($wabaField) is-invalid @enderror"
            value="{{ old($wabaField, $segment->{$wabaField} ?? '') }}" maxlength="15" pattern="[A-Za-z0-9]*"
            title="Letters and digits only, max 15" autocomplete="off">
        @error($wabaField)
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
@endforeach
