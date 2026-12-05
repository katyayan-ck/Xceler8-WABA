<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-203 / DEC-204 as data for every environment (DEC-207 F-05 — the local map was set by a script, so a server would
 * keep "Passenger 4W → RTO Taxi" while the RTO import now stores the Taxi row as Passenger, and taxi prices would fail to
 * publish). Makes the six base rows of the permit map exist and be active, with Passenger 4W → RTO Passenger /
 * insurance Passenger. Existing rows are aligned, never duplicated; other rows are left alone. down() only puts the
 * Passenger 4W row back to RTO Taxi (the DEC-203 state).
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_vehicle_pricing_permit_map';

    /** vehicle permit, wheels, RTO permit, insurance permit, label, refresh an existing row */
    private const ROWS = [
        // the last value: refresh an existing row's permits / label (only the 4-wheeler passenger row, DEC-204)
        ['PRIVATE', 4, 'Private', 'Private', 'Private - U/C (4 Wheeler)', false],
        ['GOODS', 4, 'Goods', 'Goods', 'Goods - G (4 Wheeler)', false],
        ['GOODS', 3, 'Goods', 'Goods', 'Goods - G (3 Wheeler)', false],
        ['PASSENGER', 4, 'Passenger', 'Passenger', 'Passenger (4 Wheeler) — taxi price', true],
        ['PASSENGER', 3, 'Passenger', 'Passenger', 'Passenger - P (3 Wheeler)', false],
        ['MISC', null, 'Ambulance', 'Misc', 'Ambulance (Misc.)', false],
    ];

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        $now = now();
        foreach (self::ROWS as [$permit, $wheels, $rto, $insu, $label, $refresh]) {
            $match = DB::table(self::TABLE)->where('vehicle_permit', $permit)->whereNull('deleted_at')
                ->when($wheels === null, fn ($q) => $q->whereNull('wheels'), fn ($q) => $q->where('wheels', $wheels));
            $row = (clone $match)->orderByDesc('is_active')->orderByDesc('id')->first();
            if ($row === null) {
                DB::table(self::TABLE)->insert(['vehicle_permit' => $permit, 'wheels' => $wheels, 'rto_permit' => $rto, 'insu_permit' => $insu,
                    'label' => $label, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
            } elseif ($refresh) {
                DB::table(self::TABLE)->where('id', $row->id)->update(['rto_permit' => $rto, 'insu_permit' => $insu, 'label' => $label, 'is_active' => 1, 'updated_at' => $now]);
            } elseif (! $row->is_active) {
                DB::table(self::TABLE)->where('id', $row->id)->update(['is_active' => 1, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            DB::table(self::TABLE)->where('vehicle_permit', 'PASSENGER')->where('wheels', 4)->whereNull('deleted_at')
                ->update(['rto_permit' => 'Taxi', 'label' => 'Taxi - T (4 Wheeler)', 'updated_at' => now()]);
        }
    }
};
