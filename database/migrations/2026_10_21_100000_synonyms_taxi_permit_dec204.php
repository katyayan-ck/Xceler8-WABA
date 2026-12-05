<?php

use App\Services\Utils\SynonymService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-204 (owner 20-10) as data for every environment (DEC-207 F-05 — there is no synonyms screen, so the change made on
 * the local database would never reach UAT / production): the RTO sheet's "Taxi" permit is stored as Passenger
 * (Permit synonym TAXI → Passenger), and "PASSENGER VEHICLE" is no longer a synonym of the PV segment. Idempotent;
 * down() restores the previous state.
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_utils_synonyms';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        $now = now();
        $taxi = DB::table(self::TABLE)->where('entity_type', 'Permit')->where('synonym', 'TAXI')->first();
        if ($taxi === null) {
            DB::table(self::TABLE)->insert(['entity_type' => 'Permit', 'canonical' => 'Passenger', 'synonym' => 'TAXI', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        } else {
            DB::table(self::TABLE)->where('id', $taxi->id)->update(['canonical' => 'Passenger', 'is_active' => 1, 'deleted_at' => null, 'deleted_by' => null, 'updated_at' => $now]);
        }
        DB::table(self::TABLE)->where('entity_type', 'Segment')->where('synonym', 'PASSENGER VEHICLE')->whereNull('deleted_at')
            ->update(['deleted_at' => $now, 'updated_at' => $now]);
        app(SynonymService::class)->forgetCache('Permit');
        app(SynonymService::class)->forgetCache('Segment');
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        DB::table(self::TABLE)->where('entity_type', 'Permit')->where('synonym', 'TAXI')->where('canonical', 'Passenger')->update(['deleted_at' => now()]);
        DB::table(self::TABLE)->where('entity_type', 'Segment')->where('synonym', 'PASSENGER VEHICLE')->update(['deleted_at' => null, 'deleted_by' => null]);
        app(SynonymService::class)->forgetCache('Permit');
        app(SynonymService::class)->forgetCache('Segment');
    }
};
