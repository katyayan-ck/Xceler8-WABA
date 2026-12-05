<?php

use App\Services\KeywordValueService;
use App\Services\OrgService;
use App\Services\Utils\SynonymService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-304 (owner 24-11: "do a one-time pass over the concern sheet and update the tree by your findings, add the new
 * ones"): the Category / Sub-category / Cause values of the Sarathi Concerns sheet (14-11 file) added to the service tree
 * of DEC-303, each under the parent it appears with — a value already in the tree is matched on letters and digits only
 * ("After sales" = After Sales) and only gets the new parent; "Wheels and Tires" is a synonym of Wheels & Tyres. Causes:
 * the standard dealer causes only — "NA" and the typed remarks of the Cause column are not causes and are not added.
 * Also the Service Category / Service Type lists (`SVC_SERVICE_CATEGORY`, `SVC_SERVICE_TYPE`) with the values of RO Open
 * (ServiceCategory / ServiceType PicklistValue) and the Concerns sheet's Repair Order: Service Type.
 */
return new class extends Migration
{
    /** keyword code => [keyword name, description] */
    private const KEYWORDS = [
        'SVC_SERVICE_CATEGORY' => ['Service Category', 'Service: RO Open ServiceCategory — Service → Concern dropdown (DEC-304)'],
        'SVC_SERVICE_TYPE' => ['Service Type', 'Service: RO Open ServiceType / Concerns Repair Order: Service Type — Service → Concern dropdown (DEC-304)'],
    ];

    private const SERVICE_CATEGORIES = ['Free Service', 'Paid Service', 'Pre-Sale/PDI', 'Repair', 'Bodyshop', 'Quick RO', 'Accessories', 'Charging'];

    private const SERVICE_TYPES = ['PAID SERVICE', 'PDI SERVICE', 'RUNNING REPAIR', '1ST FREE SERVICE', '2ND FREE SERVICE', '3RD FREE SERVICE',
        '4TH FREE SERVICE', 'ACCIDENTAL', 'Quick RO', 'PRESALE', 'CAMPAIGN', 'FC WORK', 'Service Accessories', 'Sales Accessories', 'Charging',
        'BODY BUILDING', 'SERVICE ACTION'];

    /** primary => [secondary …] — the Concerns sheet's Category > Sub-category pairs */
    private const PAIRS = [
        'After Sales' => ['Behaviour', 'Charges', 'Customer Demand', 'Delay', 'Infrastructure', 'Service Quality', 'Third Party'],
        'Customer Demand' => ['Customer Higher Expectations'],
        'Dealer Handling' => ['App/SW Related', 'Behaviour', 'Dealer Staff', 'Dealer Staff Behavior', 'Delay', 'Documentation', 'Overcharging',
            'Parts/Price/Accessories', 'Service Quality', 'Warranty/Extended Warranty'],
        'Home Charger' => ['Charge in'],
        'M And M Related' => ['Accessory Related', 'Product'],
        'Parts' => ['Current Model', 'Non Current Model'],
        'Product' => ['Body', 'Brake', 'Chassis', 'Cooling System', 'EAT', 'EV Battery Pack', 'EV Charger', 'Electrical', 'Engine Diesel',
            'Engine Gasoline', 'Fuel', 'Glass, Seal, Mechanism', 'HVAC', 'Infotainment', 'Intake Air System', 'Product Definition',
            'Product Performance', 'Steering', 'Suspension', 'Transmission', 'Wheels & Tyres'],
        'Service' => ['Behaviour', 'Responsiveness', 'Service Experience', 'Service Quality', 'Timeliness of Service'],
        'Service Query' => ['Documentation'],
    ];

    /** cause => [secondary …] — the standard causes of the Concerns sheet with the sub-categories they appear under */
    private const CAUSES = [
        'Workforce Training' => ['Behaviour', 'Charges', 'Infrastructure', 'Service Quality', 'Electrical', 'Product Performance'],
        'Workforce Adequacy' => ['Behaviour', 'Delay', 'Service Quality'],
        'SOP Adherence' => ['Delay', 'Infrastructure', 'Service Quality', 'Third Party', 'Infotainment'],
        'Final Approval Adherence' => ['Charges', 'Delay'],
        'Empowerment Utilisation' => ['Customer Demand'],
        'Tools / Equipment Availability' => ['Service Quality'],
        'Communication / Follow Through' => ['Third Party'],
        'Appointment Process' => ['Delay'],
        'Availability of Amenities' => ['Infrastructure'],
        'Workshop Capacity' => ['Delay'],
        'Delay in Repair' => ['Delay'],
        'Additional Job Identified' => ['Delay'],
        'Delay in Diagnosis' => ['Delay'],
        'Dealer Inventory Correction' => ['Current Model'],
        'Process Alignment / Workforce Quality' => ['Documentation'],
        'Charger Failure - Multiple Times' => ['Charge in'],
    ];

    /** keyword => [canonical value => [the sheet's spelling …]] (spellings the letters-only match cannot join) */
    private const SYNONYMS = [
        'SVC_CONCERN_SECONDARY' => ['Wheels & Tyres' => ['Wheels and Tires']],
        'SVC_CONCERN_CAUSE' => ['Charger Failure - Multiple Times' => ['Charger Failure - Multiple time']],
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
        foreach (self::SERVICE_CATEGORIES as $value) {
            $this->value('SVC_SERVICE_CATEGORY', $value, []);
        }
        foreach (self::SERVICE_TYPES as $value) {
            $this->value('SVC_SERVICE_TYPE', $value, []);
        }
        $secondaryIds = [];
        foreach (self::PAIRS as $primary => $secondaries) {
            $primaryId = $this->value('SVC_CONCERN_PRIMARY', $primary, []);
            foreach ($secondaries as $secondary) {
                $secondaryIds[$secondary] = $this->value('SVC_CONCERN_SECONDARY', $secondary, [$primaryId]);
            }
        }
        foreach (self::CAUSES as $cause => $secondaries) {
            $this->value('SVC_CONCERN_CAUSE', $cause, array_map(fn (string $s) => $secondaryIds[$s], $secondaries));
        }
        if (Schema::hasTable('xlr8_utils_synonyms')) {
            foreach (self::SYNONYMS as $keyword => $values) {
                foreach ($values as $canonical => $spellings) {
                    $code = DB::table('xlr8_utils_keyvalue')->where('keyword_code', $keyword)->where('id', $this->value($keyword, $canonical, []))->value('code');
                    foreach ($spellings as $spelling) {
                        if (! DB::table('xlr8_utils_synonyms')->where('entity_type', $keyword)->where('synonym', $spelling)->exists()) {
                            DB::table('xlr8_utils_synonyms')->insert(['entity_type' => $keyword, 'canonical' => $code,
                                'synonym' => $spelling, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
                        }
                    }
                }
            }
        }
        $this->forget();
    }

    /**
     * Removes the two service lists and the synonyms added here. The tree values added here stay (they may already carry
     * codes on concern rows); roll back DEC-303 to remove the whole tree.
     */
    public function down(): void
    {
        if (! Schema::hasTable('xlr8_utils_keyvalue')) {
            return;
        }
        DB::table('xlr8_utils_keyvalue')->whereIn('keyword_code', array_keys(self::KEYWORDS))->delete();
        DB::table('xlr8_utils_keyword_master')->whereIn('code', array_keys(self::KEYWORDS))->delete();
        if (Schema::hasTable('xlr8_utils_synonyms')) {
            foreach (self::SYNONYMS as $keyword => $values) {
                DB::table('xlr8_utils_synonyms')->where('entity_type', $keyword)->whereIn('synonym', array_merge(...array_values($values)))->delete();
            }
        }
        $this->forget();
    }

    /**
     * The id of a value — matched on letters and digits only (an existing spelling wins), else added — with the parents
     * appended to its comma-separated `parent_id`.
     *
     * @param  list<int>  $parents
     */
    private function value(string $keyword, string $value, array $parents): int
    {
        $norm = fn (string $v): string => (string) preg_replace('/[^a-z0-9]+/', '', mb_strtolower($v));
        $row = DB::table('xlr8_utils_keyvalue')->where('keyword_code', $keyword)->whereNull('deleted_at')->get()
            ->first(fn ($r) => $norm((string) $r->value) === $norm($value));
        if ($row !== null) {
            $ids = array_values(array_filter(array_map('trim', explode(',', (string) $row->parent_id)), fn ($id) => $id !== ''));
            $merged = array_values(array_unique([...$ids, ...array_map('strval', $parents)]));
            if ($merged !== $ids) {
                DB::table('xlr8_utils_keyvalue')->where('id', $row->id)->update(['parent_id' => implode(',', $merged) ?: null, 'updated_at' => now()]);
            }

            return (int) $row->id;
        }
        $code = self::code($value);

        return (int) DB::table('xlr8_utils_keyvalue')->insertGetId([
            'keyword_code' => $keyword, 'code' => $code, 'key' => $code, 'value' => $value,
            'parent_id' => $parents === [] ? null : implode(',', $parents),
            'status' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private static function code(string $value): string
    {
        return substr(trim((string) preg_replace('/[^A-Z0-9]+/', '_', mb_strtoupper($value)), '_'), 0, 150);
    }

    private function forget(): void
    {
        foreach (['SVC_CONCERN_PRIMARY', 'SVC_CONCERN_SECONDARY', 'SVC_CONCERN_CAUSE', ...array_keys(self::KEYWORDS)] as $keyword) {
            KeywordValueService::clearCache($keyword);
        }
        app(SynonymService::class)->forgetCache();
        OrgService::forgetCaches();
    }
};
