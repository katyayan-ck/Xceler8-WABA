<?php

declare(strict_types=1);

namespace App\Services\Platform\Privacy;

use App\Models\Admin\Person;
use App\Models\Module\Booking\Booking;
use App\Support\Privacy\BlindIndex;
use App\Support\Privacy\EncryptedIdentifier;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;

/**
 * Re-encrypts Aadhaar / PAN (D-10) that were encrypted with another server's `APP_KEY` — after a reference copy from
 * dev is loaded into stage / UAT (DEC-218, U-5). Each value is decrypted with the given source key and encrypted again
 * with this server's key; its blind index is recomputed. A value this server can already read, or a plain one (not yet
 * encrypted), is encrypted with this key; a value neither key can read is counted as `unreadable` and left alone.
 * Writes are base-query updates of the one column (no events, no audit rows) — a reviewed bulk tool.
 *
 *   app(IdentifierRekeyService::class)->run('base64:…source key…', apply: false);
 *   // ['rekeyed' => 160, 'already' => 0, 'plain' => 0, 'unreadable' => 0]
 */
final class IdentifierRekeyService
{
    /** model => [column => [blind-index type, hash column|null]] */
    private const COLUMNS = [
        Person::class => ['aadhaar_no' => ['aadhaar', 'aadhaar_hash'], 'pan_no' => ['pan', 'pan_hash']],
        Booking::class => ['adhar_no' => ['aadhaar', null], 'pan_no' => ['pan', null]],
    ];

    /**
     * @return array{rekeyed: int, already: int, plain: int, unreadable: int}
     */
    public function run(string $fromKey, bool $apply): array
    {
        $source = $this->encrypter($fromKey);
        $out = ['rekeyed' => 0, 'already' => 0, 'plain' => 0, 'unreadable' => 0];

        foreach (self::COLUMNS as $class => $columns) {
            $model = new $class;
            $model->newQueryWithoutScopes()->select([$model->getKeyName(), ...array_keys($columns)])
                ->chunkById(500, function ($rows) use ($model, $columns, $source, $apply, &$out): void {
                    foreach ($rows as $row) {
                        $changes = [];
                        foreach ($columns as $column => [$type, $hash]) {
                            $stored = $row->getRawOriginal($column);
                            if ($stored === null || $stored === '') {
                                continue;
                            }
                            [$plain, $kind] = $this->read((string) $stored, $source);
                            $out[$kind]++;
                            if ($plain === null || $kind === 'already') {
                                continue;
                            }
                            $changes[$column] = Crypt::encryptString($plain);
                            if ($hash !== null) {
                                $changes[$hash] = BlindIndex::of($type, $plain);
                            }
                        }
                        if ($apply && $changes !== []) {
                            $model->newQueryWithoutScopes()->whereKey($row->getKey())->toBase()->update($changes);
                        }
                    }
                });
        }

        return $out;
    }

    /**
     * The plain value and how it was read: `rekeyed` (source key), `already` (this key), `plain`, `unreadable`.
     *
     * @return array{0: string|null, 1: 'rekeyed'|'already'|'plain'|'unreadable'}
     */
    private function read(string $stored, Encrypter $source): array
    {
        if (! EncryptedIdentifier::isEncrypted($stored)) {
            return [$stored, 'plain'];
        }
        try {
            return [Crypt::decryptString($stored), 'already'];
        } catch (DecryptException) {
        }
        try {
            return [$source->decryptString($stored), 'rekeyed'];
        } catch (DecryptException) {
            return [null, 'unreadable'];
        }
    }

    private function encrypter(string $key): Encrypter
    {
        $raw = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
        if (! is_string($raw) || ! Encrypter::supported($raw, (string) config('app.cipher'))) {
            throw new InvalidArgumentException('The source key is not a valid APP_KEY for '.config('app.cipher').'.');
        }

        return new Encrypter($raw, (string) config('app.cipher'));
    }
}
