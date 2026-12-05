<?php

use App\Services\KeywordValueService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-279 (owner 20-11): merge the duplicate key values into their main value, then soft-delete the duplicate.
 *
 * TRANSMISSION AUTOMATIC_1 → AUTOMATIC, MANUAL_1 → MANUAL · DRIVETRAIN FWD_1 → FWD, RWD_1 → RWD ·
 * BODY_TYPE CHASSIS_1 → CHASSIS, COMPLETE_1 → COMPLETE.
 *
 * References move first: id columns (variant `body_type_id`) and the columns that store the code (bookings, RTO rules,
 * pricing profile). Transmission / drivetrain are stored as text labels, so nothing moves for them. FWD / RWD get upper-case
 * labels. down() restores the six rows (the moved references stay on the main value).
 */
return new class extends Migration
{
    private const KV = 'xlr8_utils_keyvalue';

    /** keyword => [duplicate code => main code] */
    private const MERGE = [
        'TRANSMISSION' => ['AUTOMATIC_1' => 'AUTOMATIC', 'MANUAL_1' => 'MANUAL'],
        'DRIVETRAIN' => ['FWD_1' => 'FWD', 'RWD_1' => 'RWD'],
        'BODY_TYPE' => ['CHASSIS_1' => 'CHASSIS', 'COMPLETE_1' => 'COMPLETE'],
    ];

    /** keyword => [table => [column, holds the id (true) or the code (false)]] */
    private const REFERENCES = [
        'BODY_TYPE' => [
            'xlr8_vehicle_variant' => [['body_type_id', true]],
            'xlr8_booking_master' => [['body_type', false]],
            'xlr8_booking_rto' => [['body_type', true]],   // an INT column: the key-value id
            'xlr8_booking_insurance' => [['vh_body_type', false]],
            'xlr8_booking_rto_rule' => [['body_type', false]],
            'xlr8_vehicle_pricing_profile' => [['body_type', false]],
        ],
    ];

    /** main code => upper-case label */
    private const LABELS = ['DRIVETRAIN' => ['FWD' => 'FWD', 'RWD' => 'RWD']];

    public function up(): void
    {
        if (! Schema::hasTable(self::KV)) {
            return;
        }
        $now = now();
        DB::transaction(function () use ($now) {
            foreach (self::MERGE as $keyword => $pairs) {
                foreach ($pairs as $dupCode => $mainCode) {
                    $dup = $this->row($keyword, $dupCode);
                    $main = $this->row($keyword, $mainCode);
                    if (! $dup || ! $main) {
                        continue;
                    }
                    foreach (self::REFERENCES[$keyword] ?? [] as $table => $columns) {
                        foreach ($columns as [$column, $isId]) {
                            if (! Schema::hasColumn($table, $column)) {
                                continue;
                            }
                            DB::table($table)->where($column, $isId ? $dup->id : $dupCode)->update([$column => $isId ? $main->id : $mainCode]);
                            if (! $isId) {   // a code column that was filled with the id
                                DB::table($table)->where($column, (string) $dup->id)->update([$column => $mainCode]);
                            }
                        }
                    }
                    DB::table(self::KV)->where('id', $dup->id)->update(['deleted_at' => $now, 'is_active' => 0, 'updated_at' => $now]);
                }
            }
            foreach (self::LABELS as $keyword => $labels) {
                foreach ($labels as $code => $label) {
                    DB::table(self::KV)->where('keyword_code', $keyword)->where('code', $code)->whereNull('deleted_at')
                        ->update(['value' => $label, 'updated_at' => $now]);
                }
            }
        });
        foreach (array_keys(self::MERGE) as $keyword) {
            KeywordValueService::clearCache($keyword);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::KV)) {
            return;
        }
        foreach (self::MERGE as $keyword => $pairs) {
            DB::table(self::KV)->where('keyword_code', $keyword)->whereIn('code', array_keys($pairs))->whereNotNull('deleted_at')
                ->update(['deleted_at' => null, 'is_active' => 1, 'updated_at' => now()]);
            KeywordValueService::clearCache($keyword);
        }
    }

    private function row(string $keyword, string $code): ?object
    {
        return DB::table(self::KV)->where('keyword_code', $keyword)->where('code', $code)->whereNull('deleted_at')->first(['id']);
    }
};
