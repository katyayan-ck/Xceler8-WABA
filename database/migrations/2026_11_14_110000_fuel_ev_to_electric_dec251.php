<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * DEC-251 (owner 14-11): fuel "EV" is merged into "Electric" — the Fuel synonyms point to ELECTRIC (EV, BEV and ELECTRIC
 * stay accepted spellings) and the RTO / insurance rules stored as EV become ELECTRIC. Guarded; what it changes is noted
 * in `storage/app/private/migration-backups/dec251-{database}.json` and down() puts exactly those rows back.
 */
return new class extends Migration
{
    private const SYNONYMS = 'xlr8_utils_synonyms';

    /** @var list<string> rule tables with a fuel_type column */
    private const RULES = ['xlr8_vehicle_pricing_rto_rules', 'xlr8_vehicle_pricing_ins_base_rules'];

    public function up(): void
    {
        $note = ['synonyms' => [], 'added' => [], 'rules' => []];
        if (Schema::hasTable(self::SYNONYMS)) {
            $note['synonyms'] = DB::table(self::SYNONYMS)->where('entity_type', 'Fuel')->where('canonical', 'EV')->pluck('id')->all();
            DB::table(self::SYNONYMS)->whereIn('id', $note['synonyms'])->update(['canonical' => 'ELECTRIC', 'updated_at' => now()]);
            foreach (['ELECTRIC', 'EV', 'BEV'] as $spelling) {
                if (! DB::table(self::SYNONYMS)->where('entity_type', 'Fuel')->where('synonym', $spelling)->whereNull('deleted_at')->exists()) {
                    $note['added'][] = DB::table(self::SYNONYMS)->insertGetId(['entity_type' => 'Fuel', 'canonical' => 'ELECTRIC', 'synonym' => $spelling,
                        'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            Cache::forget('utils.synonyms.fuel');
        }
        foreach (self::RULES as $table) {
            if (Schema::hasColumn($table, 'fuel_type')) {
                $note['rules'][$table] = DB::table($table)->where('fuel_type', 'EV')->pluck('id')->all();
                DB::table($table)->whereIn('id', $note['rules'][$table])->update(['fuel_type' => 'ELECTRIC']);
            }
        }
        Storage::disk('local')->put($this->notePath(), (string) json_encode($note));
    }

    public function down(): void
    {
        if (! Storage::disk('local')->exists($this->notePath())) {
            return;
        }
        $note = (array) json_decode((string) Storage::disk('local')->get($this->notePath()), true);
        if (Schema::hasTable(self::SYNONYMS)) {
            DB::table(self::SYNONYMS)->whereIn('id', (array) ($note['synonyms'] ?? []))->update(['canonical' => 'EV']);
            DB::table(self::SYNONYMS)->whereIn('id', (array) ($note['added'] ?? []))->delete();
            Cache::forget('utils.synonyms.fuel');
        }
        foreach ((array) ($note['rules'] ?? []) as $table => $ids) {
            if (Schema::hasColumn($table, 'fuel_type')) {
                DB::table($table)->whereIn('id', (array) $ids)->update(['fuel_type' => 'EV']);
            }
        }
        Storage::disk('local')->delete($this->notePath());
    }

    private function notePath(): string
    {
        return 'private/migration-backups/dec251-'.DB::getDatabaseName().'.json';
    }
};
