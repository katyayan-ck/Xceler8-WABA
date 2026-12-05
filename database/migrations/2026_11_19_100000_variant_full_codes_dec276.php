<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-276 (owner 19-11): `xlr8_vehicle_variant.full_codes` — every full OEM code (with colour) of the vehicle,
 * space-separated, for search only (never shown). Back-filled here from code / stem_code / colours with the same rule as
 * VariantService::fullCodes() (repeated so the migration does not depend on the app code).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('xlr8_vehicle_variant', 'full_codes')) {
            Schema::table('xlr8_vehicle_variant', function (Blueprint $table) {
                $table->text('full_codes')->nullable()->after('colours')->comment('DEC-276: every full OEM code with colour, space-separated — search only');
            });
        }

        DB::table('xlr8_vehicle_variant')->select(['id', 'code', 'stem_code', 'colours'])->orderBy('id')
            ->chunkById(500, function ($rows) {
                // one UPDATE … CASE per chunk (row-by-row updates took minutes on a large copy)
                $cases = [];
                $bindings = [];
                foreach ($rows as $row) {
                    $cases[] = 'WHEN ? THEN ?';
                    array_push($bindings, $row->id, $this->fullCodes($row->code, $row->stem_code, $row->colours));
                }
                $ids = $rows->pluck('id')->all();
                DB::update('UPDATE xlr8_vehicle_variant SET full_codes = CASE id '.implode(' ', $cases).' END WHERE id IN ('
                    .implode(',', array_fill(0, count($ids), '?')).')', array_merge($bindings, $ids));
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('xlr8_vehicle_variant', 'full_codes')) {
            Schema::table('xlr8_vehicle_variant', fn (Blueprint $table) => $table->dropColumn('full_codes'));
        }
    }

    private function fullCodes(?string $code, ?string $stem, ?string $colours): ?string
    {
        $code = strtoupper(trim((string) $code));
        $stem = strtoupper(trim((string) $stem)) ?: (strlen($code) > 2 ? substr($code, 0, -2) : $code);
        $out = $code !== '' ? [$code => true] : [];
        if ($stem !== '' && $stem !== $code) {
            foreach (array_filter(array_map('trim', explode(',', (string) $colours))) as $pair) {
                $colour = strtoupper(trim(explode(':', $pair, 2)[0]));
                if ($colour !== '') {
                    $out[$stem.$colour] = true;
                }
            }
        }

        return $out === [] ? null : implode(' ', array_keys($out));
    }
};
