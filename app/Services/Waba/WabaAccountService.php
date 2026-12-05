<?php

declare(strict_types=1);

namespace App\Services\Waba;

use App\Exceptions\Waba\WabaApiException;
use App\Models\Waba\WabaAccount;
use App\Models\Waba\WabaCampaign;
use App\Services\Platform\Comms\Drivers\WhatsApp\WhatsAppCloudDriver;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * WhatsApp accounts (WABA master, DEC-291; ported): save the account (provider, name, phone, phone number ID, WABA ID, API
 * key …), check it against the API, delete it. An empty API key / app secret on edit keeps the stored one. The only writer
 * of `xlr8_waba_accounts` (DEC-177 sole writer); a new account gets its code WA0001, WA0002 …
 *
 *   app(WabaAccountService::class)->save(null, ['provider' => 'META', 'name' => 'BMPL Sales', 'display_phone' => '+91 98…', …]);
 */
class WabaAccountService
{
    /** Inject `WhatsAppCloudDriver`. */
    public function __construct(private readonly WhatsAppCloudDriver $api) {}

    /**
     * Create (no account) or update an account; returns it saved.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(?WabaAccount $account, array $data): WabaAccount
    {
        $data['provider'] = strtoupper((string) ($data['provider'] ?? $account->provider ?? config('waba.default_provider', 'JSCORETECH')));
        $meta = $data['provider'] === 'META';
        $data = Validator::make($data, [
            'provider' => ['required', Rule::in(array_keys(WabaAccount::PROVIDERS))],
            'name' => ['required', 'string', 'max:150'],
            'display_phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 \-]{8,20}$/'],
            // the Cloud API needs Meta's IDs; wa.jscoretech.com knows the number from the API key
            'phone_number_id' => [$meta ? 'required' : 'nullable', 'string', 'max:64', 'regex:/^[0-9]+$/',
                Rule::unique('xlr8_waba_accounts', 'phone_number_id')->whereNull('deleted_at')->ignore($account?->id)],
            'waba_id' => [$meta ? 'required' : 'nullable', 'string', 'max:64', 'regex:/^[0-9]+$/'],
            'access_token' => [$account && $account->provider === $data['provider'] ? 'nullable' : 'required', 'string', 'min:8', 'max:2000'],
            'app_id' => ['nullable', 'string', 'max:64', 'regex:/^[0-9]+$/'],
            'app_secret' => ['nullable', 'string', 'max:255'],
            'api_version' => ['nullable', 'string', 'regex:/^v[0-9]{1,2}\.[0-9]$/'],
            'webhook_verify_token' => ['nullable', 'string', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'phone_number_id.regex' => 'The phone number ID is the numeric ID from Meta (WhatsApp Manager → API Setup), not the phone number.',
            'phone_number_id.unique' => 'This phone number ID is already in the WABA master.',
            'api_version.regex' => 'Use a Graph API version like v23.0.',
        ], ['access_token' => 'API key', 'display_phone' => 'phone number', 'waba_id' => 'WABA ID'])->validate();

        $account ??= new WabaAccount(['code' => $this->nextCode(), 'api_version' => (string) config('waba.api_version', 'v23.0'), 'is_active' => true]);
        $account->fill([
            'name' => trim($data['name']),
            'display_phone' => trim($data['display_phone']),
            'provider' => $data['provider'],
            'phone_number_id' => (string) ($data['phone_number_id'] ?? ''),
            'waba_id' => (string) ($data['waba_id'] ?? ''),
        ]);
        // optional fields (not on the account form): change only when given, so a save never clears them
        foreach (['app_id', 'webhook_verify_token'] as $field) {
            if (array_key_exists($field, $data)) {
                $account->{$field} = $data[$field] ?: null;
            }
        }
        if (! empty($data['api_version'])) {
            $account->api_version = $data['api_version'];
        }
        if (array_key_exists('is_active', $data)) {
            $account->is_active = (bool) $data['is_active'];
        }
        if (! empty($data['access_token'])) {
            $account->access_token = trim($data['access_token']);
        }
        if (! empty($data['app_secret'])) {
            $account->app_secret = trim($data['app_secret']);
        }
        $account->save();

        return $account;
    }

    /**
     * Call Meta with the stored IDs and key; on success keep the verified name and quality rating.
     *
     * @return array<string, mixed> Meta's phone number profile
     *
     * @throws WabaApiException
     */
    public function verify(WabaAccount $account): array
    {
        $profile = $this->api->phoneNumber($account);
        $account->fill([
            'verified_name' => $profile['verified_name'] ?? null,
            'quality_rating' => $profile['quality_rating'] ?? null,
            'last_verified_at' => now(),
        ])->save();

        return $profile;
    }

    /** Delete (soft) unless a campaign is scheduled or running on it. */
    public function delete(WabaAccount $account): void
    {
        if (WabaCampaign::query()->where('account_code', $account->code)->whereIn('status', ['SCHEDULED', 'RUNNING'])->exists()) {
            throw ValidationException::withMessages(['account' => 'A campaign is scheduled or running on this account; cancel it first.']);
        }
        $account->delete();
    }

    /** The next account code: WA + 4 digits (the highest stored number + 1, deleted ones included). */
    private function nextCode(): string
    {
        $last = WabaAccount::withTrashed()->where('code', 'like', 'WA%')->orderByDesc('id')->value('code');

        return 'WA'.str_pad((string) ((int) substr((string) $last, 2) + 1), 4, '0', STR_PAD_LEFT);
    }
}
