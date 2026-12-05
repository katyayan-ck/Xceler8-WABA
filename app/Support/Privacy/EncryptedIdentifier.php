<?php

declare(strict_types=1);

namespace App\Support\Privacy;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Eloquent cast for an identifier stored encrypted at rest (DEC-216, finding D-10 — Aadhaar / PAN). Writing encrypts the
 * value (Laravel's encrypter, `APP_KEY`) and, when a hash column is named, fills it with the BlindIndex; a blank value
 * is stored as NULL (so "missing KYC" checks keep working). Reading decrypts; a value that is not encrypted yet (rows
 * before the migration) is returned as it is, so nothing breaks while data is being converted.
 *
 *   protected $casts = ['aadhaar_no' => EncryptedIdentifier::class.':aadhaar,aadhaar_hash'];
 *
 * @implements CastsAttributes<string|null, string|null>
 */
final class EncryptedIdentifier implements CastsAttributes
{
    /** `$type` names the blind-index key; `$hashColumn` (optional) receives the index. */
    public function __construct(private readonly string $type = 'id', private readonly ?string $hashColumn = null) {}

    /** @param  array<string, mixed>  $attributes */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return self::decrypt($value);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, string|null>
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        $plain = is_scalar($value) ? trim((string) $value) : '';
        // a value that is already encrypted (e.g. copied from another row) is kept as it is
        if ($plain !== '' && self::isEncrypted($plain)) {
            $decrypted = (string) self::decrypt($plain);

            return [$key => $plain] + ($this->hashColumn ? [$this->hashColumn => BlindIndex::of($this->type, $decrypted)] : []);
        }
        $out = [$key => $plain === '' ? null : Crypt::encryptString($plain)];
        if ($this->hashColumn) {
            $out[$this->hashColumn] = BlindIndex::of($this->type, $plain);
        }

        return $out;
    }

    /** The plain value of a stored one (encrypted or not yet), null for blank. */
    public static function decrypt(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return Crypt::decryptString((string) $value);
        } catch (DecryptException) {
            return (string) $value;   // not encrypted yet
        }
    }

    /** Whether a stored value is a Laravel encryption payload. */
    public static function isEncrypted(string $value): bool
    {
        $json = json_decode((string) base64_decode($value, true), true);

        return is_array($json) && isset($json['iv'], $json['value'], $json['mac']);
    }
}
