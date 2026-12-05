<?php

use App\Services\KeywordValueService;
use App\Services\OrgService;
use App\Services\Utils\SynonymService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-303 (owner 24-11: the RULES sheet of the Sarathi workbook, loaded once into Utilities → Keyword master):
 *  - SVC_CONCERN_CATEGORY → SVC_CONCERN_SOURCE: each Concern Source under its category (the "Rules" column);
 *  - SVC_CONCERN_PRIMARY → SVC_CONCERN_SECONDARY → SVC_CONCERN_CAUSE: the service description tree (Category /
 *    Sub-category / Cause by CXH), parents as ids, comma-separated when a value has several (as enquiry source / sub-source).
 * Spellings corrected (owner 24-11); the sheet's spellings are synonyms (type = keyword code). A value code is the value
 * upper-cased with every other character run as "_".
 */
return new class extends Migration
{
    /** keyword code => [keyword name, description] */
    private const KEYWORDS = [
        'SVC_CONCERN_CATEGORY' => ['Service Concern Category', 'Service concerns: the category of a Concern Source — the "Rules" column (DEC-303)'],
        'SVC_CONCERN_SOURCE' => ['Service Concern Source', 'Service concerns: Concern Source; parent = its category (DEC-303)'],
        'SVC_CONCERN_PRIMARY' => ['Service Concern Primary', 'Service concern tree, level 1 — Category by CXH (DEC-303)'],
        'SVC_CONCERN_SECONDARY' => ['Service Concern Secondary', 'Service concern tree, level 2 — Sub-category by CXH; parent = primary (DEC-303)'],
        'SVC_CONCERN_CAUSE' => ['Service Concern Cause', 'Service concern tree, level 3 — Cause; parent = secondary (DEC-303)'],
    ];

    /** source => category (the RULES sheet, rows 2–16) */
    private const SOURCES = [
        'WA Concern' => 'WA BOT', 'SER_MRC_E Mail to Customer Care' => 'ESCALATED', 'Service_Intello' => 'INTELLO',
        'SER_MRC_Inbound' => 'ESCALATED', 'SER_HO_Top Executives' => 'ESCALATED', 'SER_MRC_Social Media_Regular' => 'ESCALATED',
        'SER_HO_Senior Management' => 'ESCALATED', 'NVD+30 Detractors Intello' => 'SALES', 'Intello_Bodyshop_RO' => 'INTELLO',
        'Service_Phone - Inbound_Dealer Inbound' => 'DEALER', 'Service_Complaints Website_Consumer Forum' => 'ESCALATED',
        'SER_MRC_Incident' => 'ESCALATED', 'Service_Phone - Inbound_RSA' => 'RSA', 'MOCS' => 'INTELLO',
        'Service_Phone - Inbound_AO Inbound' => 'DEALER',
    ];

    /** primary => [secondary => [cause …]] (the RULES sheet, rows 19–60, spellings corrected) */
    private const TREE = [
        'Product' => [
            'Axle' => [], 'Body' => [], 'Brake' => [], 'Chassis' => [], 'Cooling System' => [], 'EAT' => [], 'Electrical' => [],
            'Engine Diesel' => [], 'Engine Gasoline' => [], 'EV Motor' => [], 'EV Battery Pack' => [], 'EV-DCDC / DVDC' => [],
            'EV Charger' => [], 'Exhaust' => [], 'Fuel' => [], 'HVAC' => [], 'Driver Assistance System' => [], 'Infotainment' => [],
            'Intake Air System' => [], 'Pedal & Shifter Cable' => [], 'Seat' => [], 'Glass, Seal, Mechanism' => [], 'Trim' => [],
            'EV-BMS / MCU' => [], 'Product Definition' => [], 'Steering' => [], 'Suspension' => [], 'Transmission' => [],
            'Wheels & Tyres' => [],
        ],
        'Parts' => ['Current Model' => [], 'Non Current Model' => []],
        'Home Charger' => ['Charge in' => []],
        'After Sales' => [
            'Service Quality' => ['Poor Washing & Cleaning', 'All Job Not Done', 'Wrong Diagnosis', 'Bodyshop Poor Repair', 'Poor Workmanship', 'Accessories Related'],
            'Delay' => ['Workshop Overloaded', 'Workshop Inefficiency', 'Additional Job Identified', 'Workforce Inadequacy',
                'Tool / Equipment Unavailability / Not Working', 'Delay in Diagnosis', 'Delay in RO Opening / Closing Process', 'Delay in Appointment',
                'Insurance / Documentation Delay'],
            'Charges' => ['Overcharging', 'Transparency / No Explanation of Charges'],
            'Infrastructure' => ['Pickup & Drop', 'Workshop Amenities / Cleanliness', 'ID / Digital / Documentation', 'Vehicle Damaged During Service'],
            'Behaviour' => ['Unprofessional Behaviour', 'Lack of Knowledge', 'Items missed from Vehicle', 'Lack of Response / Engagement'],
            'Third Party' => ['MRC', 'Road Side Assistance', 'Insurance Related', 'OEM Tyre / Battery / Infotainment'],
            'Customer Demand' => ['Cost Expectation - FOC / Parts / Labour', 'Warranty / Insurance Related', 'Non Genuine Accessories / Modification', 'Time Expectation'],
        ],
    ];

    /** keyword => [canonical value => [the sheet's spelling …]] */
    private const SYNONYMS = [
        'SVC_CONCERN_SECONDARY' => ['Brake' => ['Break']],
        'SVC_CONCERN_CAUSE' => [
            'Bodyshop Poor Repair' => ['Bosyshop Poor Repair'], 'Workshop Inefficiency' => ['Workshop Inefficieny'],
            'Tool / Equipment Unavailability / Not Working' => ['Tool Enquipment Unavailability / Not Working'],
            'Non Genuine Accessories / Modification' => ['Non Genuine Accessiries / Modification'], 'Time Expectation' => ['Tiime Expectation'],
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_utils_keyword_master') || ! Schema::hasTable('xlr8_utils_keyvalue')) {
            return;
        }
        foreach (self::KEYWORDS as $code => [$name, $description]) {
            if (! DB::table('xlr8_utils_keyword_master')->where('code', $code)->exists()) {
                DB::table('xlr8_utils_keyword_master')->insert(['code' => $code, 'keyword' => $name, 'description' => $description,
                    'is_recursive' => 0, 'status' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $categories = [];
        foreach (array_unique(array_values(self::SOURCES)) as $category) {
            $categories[$category] = $this->value('SVC_CONCERN_CATEGORY', $category, []);
        }
        foreach (self::SOURCES as $source => $category) {
            $this->value('SVC_CONCERN_SOURCE', $source, [$categories[$category]]);
        }
        foreach (self::TREE as $primary => $secondaries) {
            $primaryId = $this->value('SVC_CONCERN_PRIMARY', $primary, []);
            foreach ($secondaries as $secondary => $causes) {
                $secondaryId = $this->value('SVC_CONCERN_SECONDARY', $secondary, [$primaryId]);
                foreach ($causes as $cause) {
                    $this->value('SVC_CONCERN_CAUSE', $cause, [$secondaryId]);
                }
            }
        }
        if (Schema::hasTable('xlr8_utils_synonyms')) {
            foreach (self::SYNONYMS as $keyword => $values) {
                foreach ($values as $canonical => $spellings) {
                    foreach ($spellings as $spelling) {
                        if (! DB::table('xlr8_utils_synonyms')->where('entity_type', $keyword)->where('synonym', $spelling)->exists()) {
                            DB::table('xlr8_utils_synonyms')->insert(['entity_type' => $keyword, 'canonical' => self::code($canonical),
                                'synonym' => $spelling, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
                        }
                    }
                }
            }
        }
        $this->forget();
    }

    public function down(): void
    {
        if (! Schema::hasTable('xlr8_utils_keyvalue')) {
            return;
        }
        DB::table('xlr8_utils_keyvalue')->whereIn('keyword_code', array_keys(self::KEYWORDS))->delete();
        DB::table('xlr8_utils_keyword_master')->whereIn('code', array_keys(self::KEYWORDS))->delete();
        if (Schema::hasTable('xlr8_utils_synonyms')) {
            DB::table('xlr8_utils_synonyms')->whereIn('entity_type', array_keys(self::KEYWORDS))->delete();
        }
        $this->forget();
    }

    /**
     * Add one value (or add the parents to the existing one) and return its id.
     *
     * @param  list<int>  $parents
     */
    private function value(string $keyword, string $value, array $parents): int
    {
        $code = self::code($value);
        $row = DB::table('xlr8_utils_keyvalue')->where('keyword_code', $keyword)->where('code', $code)->first();
        if ($row !== null) {
            $ids = array_values(array_filter(array_map('trim', explode(',', (string) $row->parent_id)), fn ($id) => $id !== ''));
            $merged = array_values(array_unique([...$ids, ...array_map('strval', $parents)]));
            if ($merged !== $ids) {
                DB::table('xlr8_utils_keyvalue')->where('id', $row->id)->update(['parent_id' => implode(',', $merged) ?: null, 'updated_at' => now()]);
            }

            return (int) $row->id;
        }

        return (int) DB::table('xlr8_utils_keyvalue')->insertGetId([
            'keyword_code' => $keyword, 'code' => $code, 'key' => $code, 'value' => $value,
            'parent_id' => $parents === [] ? null : implode(',', $parents),
            'level' => 0, 'status' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** The value code: upper case, every other character run as "_" (ConcernKeywordService::code()). */
    private static function code(string $value): string
    {
        $code = trim((string) preg_replace('/[^A-Z0-9]+/', '_', mb_strtoupper($value)), '_');

        return substr($code !== '' ? $code : 'UNKNOWN', 0, 150);
    }

    private function forget(): void
    {
        foreach (array_keys(self::KEYWORDS) as $keyword) {
            KeywordValueService::clearCache($keyword);
        }
        app(SynonymService::class)->forgetCache();
        OrgService::forgetCaches();
    }
};
