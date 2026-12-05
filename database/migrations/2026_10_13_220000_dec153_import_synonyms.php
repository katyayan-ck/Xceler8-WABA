<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-153 (owner 13-10): the spellings found in the owner's workbooks, registered in the synonym service so every import
 * resolves them (canonical = the master code). Includes the aliases that were hard-coded in
 * AccessoryService::matchModelCode(). Additive and idempotent; down() removes exactly these rows.
 */
return new class extends Migration
{
    /** entity type => canonical code => synonyms */
    private const SYNONYMS = [
        'Model' => [
            'XUV-3XO' => ['3XO', '3-XO', '3 XO', '3-X0', '3X0', '300', '3OO', 'XUV300', 'XUV 300', 'XUV-300', 'XUV3OO', 'XUV 3OO', 'XUV 3XO', 'XUV3X0', 'XUV 3X0', 'XUV-3X0'],
            // the RevX trims sit under their own model (20 active variants) with their own add-on amounts
            'XUV3XO' => ['3XO REVX', 'XUV 3XO REVX', 'XUV3XO REVX', 'REVX'],
            'XUV3XO-EV' => ['XUV 3XO EV', 'XUV3XOEV', '3XO EV'],
            'XUV400' => ['400', '4OO', 'XUV 400', 'XUV-400', 'XUV4OO', 'XUV 4OO'],
            'XUV700' => ['700', 'XUV 700', 'XUV-700', 'XUV500', 'XUV 500'],
            'XUV7XO' => ['7XO', 'XUV 7XO', 'XUV-7XO', 'XUV7X0'],
            'BE6' => ['BE 6', 'BE-6'],
            'BE6-FE' => ['BE 6 FE', 'BE6 FE'],
            'XEV9E' => ['XEV 9E', 'XEV-9E'],
            'XEV9S' => ['XEV 9S', 'XEV-9S'],
            'THAR-ROXX' => ['THAR ROXX', 'THARROXX', 'ROXX'],
            'THAR' => ['NEW THAR'],
            'SCORPIO-N' => ['SCORPIO N', 'SCORPION', 'NEW SCORPIO'],
            'SCORPIO' => ['SCORPIO CLASSIC', 'SCORPIO-CLASSIC', 'SCORPIOCLASSIC'],
            'BOLERO-NEO' => ['BOLERO NEO', 'BOLERONEO'],
            'MAXX-HD' => ['MAXX HD'],
            'MAXX-CITY' => ['MAXX CITY', 'MAXX'],
            'PICKUP' => ['CAMPER', 'PICK-UP', 'PICK UP', 'BOLERO MAXX PIK-UP', 'BOLERO PICKUP', 'BOL CAMPER'],
            'JEETO' => ['JEETO CNG', 'JEETO DIESEL', 'JEETO PETROL', 'JEETO STRONG', 'JEETO STRONG CNG', 'JEETO STRONG DIESEL'],
            'SUPRO' => ['SUPRO-MT', 'SUPRO MT', 'SUPRO LOAD', 'SUPRO MINIVAN SHT', 'SUPRO MINITRUCK', 'SUPRO PASSENGER', 'MAXI TRUCK'],
            'UDO-ST' => ['UDO'],
            'TREO-AUTO' => ['TREO'],
            'TREO-PLUS' => ['TREO XTRA'],
            'ALFA-PASSENGER-CNG' => ['ALFA-PASSENGER', 'ALFA PASSENGER'],
            'ALFA-LOAD-PLUS' => ['ALFA-LOAD', 'ALFA LOAD', 'ALFA PLUS'],
            'E-ALFA-PLUS' => ['E-ALFA MINI', 'E ALFA MINI'],
            'E-ALFA-CARGO' => ['E-ALFA MINI LOAD', 'E ALFA MINI LOAD'],
        ],
        'SubSegment' => ['NXUV' => ['NON XUV', 'NON-XUV', 'NONXUV']],
        'Branch' => ['SUJ' => ['SJN', 'SUJANGARH']],
        'Location' => ['SUJ' => ['SJN'], 'KOL' => ['KLY'], 'NOK' => ['NKH'], 'SDR' => ['SDS']],
        'Division' => ['PRSNL' => ['BEV']],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_utils_synonyms')) {
            return;
        }
        $now = now();
        foreach (self::SYNONYMS as $type => $map) {
            foreach ($map as $canonical => $synonyms) {
                foreach ($synonyms as $synonym) {
                    $row = DB::table('xlr8_utils_synonyms')->where('entity_type', $type)->where('synonym', $synonym)->first();
                    if ($row) {
                        DB::table('xlr8_utils_synonyms')->where('id', $row->id)->update(['canonical' => $canonical, 'is_active' => 1, 'deleted_at' => null, 'updated_at' => $now]);
                    } else {
                        DB::table('xlr8_utils_synonyms')->insert(['entity_type' => $type, 'canonical' => $canonical, 'synonym' => $synonym, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
                    }
                }
            }
        }
        foreach (array_keys(self::SYNONYMS) as $type) {
            cache()->forget('utils.synonyms.'.mb_strtolower($type));   // SynonymService::mapForType() cache
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('xlr8_utils_synonyms')) {
            return;
        }
        foreach (self::SYNONYMS as $type => $map) {
            foreach ($map as $canonical => $synonyms) {
                DB::table('xlr8_utils_synonyms')->where('entity_type', $type)->where('canonical', $canonical)->whereIn('synonym', $synonyms)->delete();
            }
        }
    }
};
