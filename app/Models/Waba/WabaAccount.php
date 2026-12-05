<?php

declare(strict_types=1);

namespace App\Models\Waba;

use App\Models\BaseModel;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

/**
 * WhatsApp account (WABA master, DEC-291; ported from the WABA team's module): one WhatsApp Business number and how to
 * reach its API — `provider` META (Meta Cloud API: phone number ID, WABA ID, system-user token) or JSCORETECH
 * (wa.jscoretech.com: API key only; no webhook, so no incoming messages). The access token and app secret are stored
 * encrypted and never sent to the browser. Written only by `App\Services\Waba\WabaAccountService`.
 *
 * @property int $id
 * @property string $code business key, e.g. WA0001
 * @property string $name
 * @property string $provider META / JSCORETECH
 * @property string $display_phone
 * @property string|null $phone_number_id
 * @property string|null $waba_id
 * @property string $access_token
 * @property string|null $app_id
 * @property string|null $app_secret
 * @property string $api_version
 * @property string|null $webhook_verify_token
 * @property string|null $verified_name
 * @property string|null $quality_rating
 * @property Carbon|null $last_verified_at
 * @property bool $is_active
 */
class WabaAccount extends BaseModel
{
    protected $table = 'xlr8_waba_accounts';

    /** provider => label */
    public const PROVIDERS = ['JSCORETECH' => 'JS Coretech (wa.jscoretech.com)', 'META' => 'Meta WhatsApp Cloud API'];

    /** @var list<string> */
    protected $fillable = [
        'code', 'name', 'provider', 'display_phone', 'phone_number_id', 'waba_id', 'access_token', 'app_id', 'app_secret',
        'api_version', 'webhook_verify_token', 'verified_name', 'quality_rating', 'last_verified_at', 'is_active',
    ];

    protected $hidden = ['access_token', 'app_secret'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'access_token' => 'encrypted',
            'app_secret' => 'encrypted',
            'is_active' => 'boolean',
            'last_verified_at' => 'datetime',
        ]);
    }

    /** @return HasMany<WabaTemplate, $this> */
    public function templates(): HasMany
    {
        return $this->hasMany(WabaTemplate::class, 'account_code', 'code');
    }

    /** @return HasMany<WabaCampaign, $this> */
    public function campaigns(): HasMany
    {
        return $this->hasMany(WabaCampaign::class, 'account_code', 'code');
    }

    /** The API key with all but the last 4 characters hidden, for screens. */
    public function maskedToken(): string
    {
        if (! $this->tokenReadable()) {
            return 'unreadable: re-enter the API key';
        }
        $token = (string) $this->access_token;

        return $token === '' ? '—' : str_repeat('•', 8).substr($token, -4);
    }

    /**
     * The stored API key can be decrypted. False after APP_KEY changed (a database copied from another install): the key
     * must then be typed in again on the account's edit form.
     */
    public function tokenReadable(): bool
    {
        $stored = $this->getAttributes()['access_token'] ?? null;
        if ($stored === null || $stored === '') {
            return true;
        }
        try {
            Crypt::decryptString((string) $stored);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }

    /** Sends through wa.jscoretech.com (API key only) instead of Meta's Cloud API. */
    public function usesJscoretech(): bool
    {
        return $this->provider === 'JSCORETECH';
    }

    /** Incoming messages (and so replies, the 24-hour window, reply-linked enquiries) need the Meta webhook. */
    public function receivesReplies(): bool
    {
        return $this->provider === 'META';
    }

    /** The provider's label. */
    public function providerLabel(): string
    {
        return self::PROVIDERS[$this->provider] ?? (string) $this->provider;
    }

    /** "Name (+91 98…)" for selects. */
    public function label(): string
    {
        return $this->name.' ('.$this->display_phone.')';
    }
}
