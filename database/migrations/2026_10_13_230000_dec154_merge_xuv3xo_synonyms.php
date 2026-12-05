<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-154 (owner 13-10): the RevX model XUV3XO merges into XUV-3XO. The old code becomes a synonym of XUV-3XO; the RevX
 * spellings stop naming a model (a "3XO REVX" add-on row would otherwise collide with the "XUV 3XO" row and both would
 * be rejected — RevX amounts are scoped by OEM variant instead). Idempotent; down() restores the DEC-153 rows.
 */
return new class extends Migration
{
    private const REVX = ['3XO REVX', 'XUV 3XO REVX', 'XUV3XO REVX', 'REVX'];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_utils_synonyms')) {
            return;
        }
        $now = now();
        DB::table('xlr8_utils_synonyms')->where('entity_type', 'Model')->whereIn('synonym', self::REVX)->delete();
        $row = DB::table('xlr8_utils_synonyms')->where('entity_type', 'Model')->where('synonym', 'XUV3XO')->first();
        if ($row) {
            DB::table('xlr8_utils_synonyms')->where('id', $row->id)->update(['canonical' => 'XUV-3XO', 'is_active' => 1, 'deleted_at' => null, 'updated_at' => $now]);
        } else {
            DB::table('xlr8_utils_synonyms')->insert(['entity_type' => 'Model', 'canonical' => 'XUV-3XO', 'synonym' => 'XUV3XO', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        cache()->forget('utils.synonyms.model');   // SynonymService::mapForType() cache
    }

    public function down(): void
    {
        if (! Schema::hasTable('xlr8_utils_synonyms')) {
            return;
        }
        $now = now();
        DB::table('xlr8_utils_synonyms')->where('entity_type', 'Model')->where('synonym', 'XUV3XO')->where('canonical', 'XUV-3XO')->delete();
        foreach (self::REVX as $synonym) {
            DB::table('xlr8_utils_synonyms')->insert(['entity_type' => 'Model', 'canonical' => 'XUV3XO', 'synonym' => $synonym, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        cache()->forget('utils.synonyms.model');
    }
};
