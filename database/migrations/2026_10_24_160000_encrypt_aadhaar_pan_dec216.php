<?php

use App\Support\Privacy\BlindIndex;
use App\Support\Privacy\EncryptedIdentifier;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-216 / finding D-10 (owner 24-10 "encrypt"): Aadhaar and PAN numbers are stored encrypted (Laravel encrypter,
 * `APP_KEY` — never change it) — on persons (`aadhaar_no`, `pan_no`, with the blind-index columns `aadhaar_hash` /
 * `pan_hash` that now carry the uniqueness and the exact look-ups) and on bookings (`adhar_no`, `pan_no`). The columns
 * become TEXT (ciphertext is ~200 characters); the plaintext unique / plain indexes move to the hash columns; every
 * stored value is encrypted once (already-encrypted values are skipped, so the migration can re-run).
 * down() decrypts the values back to plaintext and restores the columns and indexes.
 */
return new class extends Migration
{
    /** @var array<string, array<string, array{type: string, hash: string|null, length: int}>> */
    private const COLUMNS = [
        'xlr8_admin_person' => [
            'aadhaar_no' => ['type' => 'aadhaar', 'hash' => 'aadhaar_hash', 'length' => 20],
            'pan_no' => ['type' => 'pan', 'hash' => 'pan_hash', 'length' => 15],
        ],
        'xlr8_booking_master' => [
            'adhar_no' => ['type' => 'aadhaar', 'hash' => null, 'length' => 15],
            'pan_no' => ['type' => 'pan', 'hash' => null, 'length' => 12],
        ],
    ];

    /** Plaintext indexes on the person table (dropped in up(), restored in down()). */
    private const PERSON_INDEXES = [
        'xlr8_admin_person_aadhaar_no_unique' => ['aadhaar_no', true], 'xlr8_admin_person_pan_no_unique' => ['pan_no', true],
        'idx_person_aadhaar' => ['aadhaar_no', false], 'idx_person_pan' => ['pan_no', false],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            if ($table === 'xlr8_admin_person') {
                foreach (array_keys(self::PERSON_INDEXES) as $index) {
                    if ($this->hasIndex($table, $index)) {
                        Schema::table($table, fn (Blueprint $t) => $t->dropIndex($index));
                    }
                }
            }
            foreach ($columns as $column => $c) {
                if (! Schema::hasColumn($table, $column)) {
                    continue;
                }
                Schema::table($table, function (Blueprint $t) use ($column, $c, $table) {
                    $t->text($column)->nullable()->change();
                    if ($c['hash'] && ! Schema::hasColumn($table, $c['hash'])) {
                        $t->char($c['hash'], 64)->nullable()->after($column);
                        $t->unique($c['hash'], $table.'_'.$c['hash'].'_unique');
                    }
                });
                // encrypt every stored value once; blank → NULL
                DB::table($table)->whereNotNull($column)->orderBy('id')->select(['id', $column])->chunkById(500, function ($rows) use ($table, $column, $c) {
                    foreach ($rows as $row) {
                        $value = trim((string) $row->{$column});
                        if ($value !== '' && EncryptedIdentifier::isEncrypted($value)) {
                            continue;
                        }
                        $update = [$column => $value === '' ? null : Crypt::encryptString($value)];
                        if ($c['hash']) {
                            $update[$c['hash']] = BlindIndex::of($c['type'], $value);
                        }
                        DB::table($table)->where('id', $row->id)->update($update);
                    }
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($columns as $column => $c) {
                if (! Schema::hasColumn($table, $column)) {
                    continue;
                }
                DB::table($table)->whereNotNull($column)->orderBy('id')->select(['id', $column])->chunkById(500, function ($rows) use ($table, $column) {
                    foreach ($rows as $row) {
                        DB::table($table)->where('id', $row->id)->update([$column => EncryptedIdentifier::decrypt($row->{$column})]);
                    }
                });
                Schema::table($table, function (Blueprint $t) use ($column, $c, $table) {
                    if ($c['hash'] && Schema::hasColumn($table, $c['hash'])) {
                        $t->dropUnique($table.'_'.$c['hash'].'_unique');
                        $t->dropColumn($c['hash']);
                    }
                    $t->string($column, $c['length'])->nullable()->change();
                });
            }
            if ($table === 'xlr8_admin_person') {
                foreach (self::PERSON_INDEXES as $index => [$column, $unique]) {
                    if (! $this->hasIndex($table, $index)) {
                        Schema::table($table, fn (Blueprint $t) => $unique ? $t->unique($column, $index) : $t->index($column, $index));
                    }
                }
            }
        }
    }

    private function hasIndex(string $table, string $index): bool
    {
        return DB::table('information_schema.statistics')->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)->where('index_name', $index)->exists();
    }
};
