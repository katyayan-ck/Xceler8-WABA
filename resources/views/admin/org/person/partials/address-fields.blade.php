{{-- Shared address field set. $address is null when adding a new one, in which case
     $types is restricted to unused address_type slots for this person. --}}
<div class="row">
    <div class="col-md-3 mb-2">
        <label for="f-address_type" class="small">Type</label>
        <select id="f-address_type" name="address_type" class="form-control form-select form-select-sm" {{ $address ? 'disabled' : '' }}>
            @foreach ($types as $type)
                <option value="{{ $type }}" {{ $address?->address_type === $type ? 'selected' : '' }}>{{ $type }}</option>
            @endforeach
        </select>
        @if ($address)
            {{-- disabled selects don't submit — resend the locked value --}}
            <input type="hidden" name="address_type" value="{{ $address->address_type }}">
        @endif
    </div>
    <div class="col-md-4 mb-2">
        <label for="f-address_line_1" class="small">Address Line 1</label>
        <input id="f-address_line_1" type="text" name="address_line_1" class="form-control form-control-sm" value="{{ $address->address_line_1 ?? '' }}">
    </div>
    <div class="col-md-5 mb-2">
        <label for="f-address_line_2" class="small">Address Line 2</label>
        <input id="f-address_line_2" type="text" name="address_line_2" class="form-control form-control-sm" value="{{ $address->address_line_2 ?? '' }}">
    </div>
    <div class="col-md-3 mb-2">
        <label for="f-landmark" class="small">Landmark</label>
        <input id="f-landmark" type="text" name="landmark" class="form-control form-control-sm" value="{{ $address->landmark ?? '' }}">
    </div>
    <div class="col-md-3 mb-2">
        <label for="f-city" class="small">City</label>
        <input id="f-city" type="text" name="city" class="form-control form-control-sm" value="{{ $address->city ?? '' }}">
    </div>
    <div class="col-md-3 mb-2">
        <label for="f-district" class="small">District</label>
        <input id="f-district" type="text" name="district" class="form-control form-control-sm" value="{{ $address->district ?? '' }}">
    </div>
    <div class="col-md-3 mb-2">
        <label for="f-taluka" class="small">Taluka</label>
        <input id="f-taluka" type="text" name="taluka" class="form-control form-control-sm" value="{{ $address->taluka ?? '' }}">
    </div>
    <div class="col-md-3 mb-2">
        <label for="f-state" class="small">State</label>
        <input id="f-state" type="text" name="state" class="form-control form-control-sm" value="{{ $address->state ?? '' }}">
    </div>
    <div class="col-md-3 mb-2">
        <label for="f-country" class="small">Country</label>
        <input id="f-country" type="text" name="country" class="form-control form-control-sm" value="{{ $address->country ?? 'India' }}">
    </div>
    <div class="col-md-3 mb-2">
        <label for="f-pincode" class="small">Pincode</label>
        <input id="f-pincode" type="text" name="pincode" class="form-control form-control-sm" value="{{ $address->pincode ?? '' }}" maxlength="6">
    </div>
</div>
