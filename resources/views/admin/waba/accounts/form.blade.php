@extends(backpack_view('blank'))

@section('title', $title)

{{-- WABA → WhatsApp Accounts: add / edit one account (provider, name, phone, API key; Meta also phone ID and WABA ID). On edit the API key stays unless a new value is typed. --}}
@section('content')
@php
    $editing = $account->exists;
    $provider = old('provider', $account->provider ?: config('waba.default_provider'));
@endphp
<div class="container-xl">
    <x-ui.page-header :title="$title" pretitle="WhatsApp · WhatsApp Accounts" :pretitle-url="route('waba.accounts.index')">
        <a href="{{ route('waba.accounts.index') }}" class="btn btn-sm btn-outline-secondary"><i class="la la-arrow-left me-1"></i>Back</a>
    </x-ui.page-header>
    @include('admin.waba._partials.errors')

    <form method="POST" action="{{ $editing ? route('waba.accounts.update', $account->code) : route('waba.accounts.store') }}" autocomplete="off">
        @csrf
        @if ($editing) @method('PUT') @endif
        <div class="row row-cards">
            <div class="col-12">
                <div class="card">
                    <div class="card-header"><h3 class="card-title">Account</h3></div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label required" for="xl-provider">WhatsApp API</label>
                                <x-ui.select name="provider" :options="\App\Models\Waba\WabaAccount::PROVIDERS" :selected="$provider" required />
                                <small class="form-hint">JS Coretech: the API key from wa.jscoretech.com (Profile → API Access Key) is all it needs. Meta: the phone number ID, WABA ID and a system-user token.</small>
                                @error('provider')<div class="text-danger small">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label required" for="name">Name</label>
                                <input type="text" class="form-control @error('name') is-invalid @enderror" id="name" name="name" maxlength="150" required
                                       value="{{ old('name', $account->name) }}" placeholder="e.g. BMPL Sales">
                                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label required" for="display_phone">Phone No.</label>
                                <input type="text" class="form-control @error('display_phone') is-invalid @enderror" id="display_phone" name="display_phone" maxlength="20" required
                                       value="{{ old('display_phone', $account->display_phone) }}" placeholder="+91 98765 43210">
                                @error('display_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6" data-provider-only="META">
                                <label class="form-label required" for="phone_number_id">Phone ID</label>
                                <input type="text" class="form-control waba-mono @error('phone_number_id') is-invalid @enderror" id="phone_number_id" name="phone_number_id" inputmode="numeric"
                                       value="{{ old('phone_number_id', $account->phone_number_id) }}" placeholder="e.g. 106540352242922">
                                <small class="form-hint">Meta's <em>Phone number ID</em> (not the phone number).</small>
                                @error('phone_number_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6" data-provider-only="META">
                                <label class="form-label required" for="waba_id">WABA ID</label>
                                <input type="text" class="form-control waba-mono @error('waba_id') is-invalid @enderror" id="waba_id" name="waba_id" inputmode="numeric"
                                       value="{{ old('waba_id', $account->waba_id) }}" placeholder="e.g. 102290129340398">
                                <small class="form-hint">WhatsApp Business Account ID.</small>
                                @error('waba_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12">
                                <label class="form-label {{ $editing ? '' : 'required' }}" for="access_token">API Key</label>
                                <textarea class="form-control waba-mono @error('access_token') is-invalid @enderror" id="access_token" name="access_token" rows="3"
                                          @required(! $editing) placeholder="{{ $editing ? 'Stored: '.$account->maskedToken().'. Leave blank to keep it.' : 'EAAG…' }}"></textarea>
                                @error('access_token')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-end gap-2 mt-3">
            <a href="{{ route('waba.accounts.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="la la-save me-1"></i>Save</button>
        </div>
    </form>
</div>
@endsection

@include('admin.waba._partials.styles')

@push('after_scripts')
<script>
    // Meta-only fields show for the Meta provider
    (function () {
        const select = document.getElementById('xl-provider');
        const apply = () => document.querySelectorAll('[data-provider-only]').forEach((el) => el.classList.toggle('d-none', el.dataset.providerOnly !== select.value));
        select.addEventListener('change', apply);
        if (window.jQuery) window.jQuery(select).on('change', apply);
        apply();
    })();
</script>
@endpush
