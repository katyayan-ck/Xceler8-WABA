<?php

use App\Services\KeywordValueService;
use App\Services\OrgService;
use App\Services\Utils\SynonymService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-305 (owner 24-11: "the cause and the concern description are interchanged — the concern description is the
 * drilled-down dropdown, the cause we will fill"): corrects DEC-303 / DEC-304.
 *  - keyword `SVC_CONCERN_CAUSE` (the RULES sheet's third level) becomes `SVC_CONCERN_DESCRIPTION` — values and synonyms
 *    move with it; the 14 dealer causes DEC-304 added to it are removed (no row used them);
 *  - one pass over the Sarathi Concerns sheet (14-11 file): each Sub-category's Concern Descriptions added under it (an
 *    existing value matched on letters and digits only; the sheet's other spellings as synonyms; the cause glued to the
 *    end of the file's cells, "NA" and typed remarks left out);
 *  - `xlr8_oem_svc_concerns`: `cxh_description_code` (the tree's third level) and `cxh_cause` (free text) replace
 *    `cxh_cause_code` and the text `concern_description_by_cxh` (dropped only when empty).
 */
return new class extends Migration
{
    private const TABLE = 'xlr8_oem_svc_concerns';

    private const OLD = 'SVC_CONCERN_CAUSE';

    private const NEW = 'SVC_CONCERN_DESCRIPTION';

    /** The dealer causes DEC-304 put in the tree by mistake (they are typed in Cause now). */
    private const NOT_DESCRIPTIONS = ['Workforce Training', 'Workforce Adequacy', 'SOP Adherence', 'Final Approval Adherence',
        'Empowerment Utilisation', 'Tools / Equipment Availability', 'Communication / Follow Through', 'Appointment Process',
        'Availability of Amenities', 'Workshop Capacity', 'Delay in Repair', 'Dealer Inventory Correction',
        'Process Alignment / Workforce Quality', 'Charger Failure - Multiple Times'];

    /** Sub-category => [Concern Description …] — the Concerns sheet (14-11), cleaned */
    private const DESCRIPTIONS = [
        'Accessory Related' => ['Accessory not available at M&M'],
        'Behaviour' => ['No Response', 'Unprofessional behaviour', 'Lack of response / engagement', 'Items missed from Vehicle', 'Behaviour', 'Lack of Knowledge'],
        'Body' => ['Poor Paint Finish/Fading', 'Water Leak', 'Dents/Distorted/Damage/Scratches - Body Panel', 'Noise - Body Panel/Roof/Hardtop', 'Fits Poorly/Gap - Body Panels'],
        'Brake' => ['Brake Ineffective'],
        'Charge in' => ['Charger not working'],
        'Charges' => ['Transparency / No Explanation of charges'],
        'Cooling system' => ['Coolant Hose leakage', 'Radiator Fan faulty'],
        'Current Model' => ['Delay from SBU', 'Dealer Stocking / Ordering Issue', 'Sporadic Part'],
        'Customer Demand' => ['Time Expectation', 'Non Genuine Accessories / Modification', 'Warranty / Insurance Related', 'Cost Expectation - FOC / Parts / Labour'],
        'Customer Higher Expectations' => ['Additional Discount /Complimentary Gestures'],
        'Dealer Staff' => ['Staff Behaviour / courtesy issues'],
        'Dealer Staff Behavior' => ['No Response'],
        'Delay' => ['Delay in RO Opening / Closing process', 'Workforce Inadequacy', 'Vehicle not ready on committed date / time', 'Delay in Appointment', 'Insurance / Documentation delay', 'Workshop overloaded', 'Delay in Diagnosis', 'Additional job identified'],
        'Documentation' => ['Contact details changed without consent', 'Incorrect Vehicle / Customer Details', 'Bill not provided'],
        'EAT' => ['PM sensor faulty'],
        'EV-Battery pack' => ['Wall mounted charger not working', 'HV battery heating up'],
        'Electrical' => ['Remote / Key Less Entry Trouble', 'Accelerator Pedal Not Working', 'ECU failure', 'Wiring Harness - Burnt/Damage/short', 'Alternator Failure', 'Airbag not deployed', 'MBFM failure', 'Battery failure', 'Ignition Switch Trouble'],
        'Engine Diesel' => ['Unusual Noise/Vibration from Engine Compartment', 'Overheating', 'Excessive Coolant Consumption', 'Oil pressure sensor failure', 'Turbo charger failure', 'Engine part failure', 'Poor Pickup/acceleration', 'Accelerator Pedal Not Working', 'Leak - Engine oil', 'Engine Belt/Pulley Failure', 'Excessive Engine Oil Consumption'],
        'Engine Gasoline' => ['Poor Pickup/acceleration'],
        'Fuel' => ['FDM failure'],
        'Glass,Seal,Mechanism' => ['Glass breakage - Windshield/Door/Sunroof', 'Power Window Not Working', 'IRVM Failure', 'Door lock/ Latches failure'],
        'HVAC' => ['AC Not Working', 'Compressor failure', 'Windshield/Windows fogging', 'Foul Smell With AC ON'],
        'Infotainment' => ['Audio Remote Not Working', 'Poor Radio Reception/Sound quality', 'Screen blank/hang issue', 'VMS System Malfunction', 'AdrenoX app trouble', 'eSIM connectivity failure', 'Silver box failure'],
        'Infrastructure' => ['Vehicle Damaged During Service', 'Workshop amenities / cleanliness', 'ID / Digital / Documentation'],
        'Intake Air system' => ['Intake pipe/hoses failure'],
        'Non Current Model' => ['Sporadic Part', 'Delay from SBU'],
        'Parts/Price/Accessories' => ['ETA not available / adhered'],
        'Product Definition' => ['Fuel Efficiency / EV Range', 'Performance (NVH / Power etc)', 'Aesthetics (Gaps / Fit_Finish / Paint etc)'],
        'Product Performance' => ['Customer Awareness Gap'],
        'Responsiveness' => ['Responsiveness'],
        'Service Experience' => ['Service Experience'],
        'Service Quality' => ['Poor Workmanship', 'Poor Washing / Cleaning', 'Poor Quality of Repair', 'All Job Not Done', 'Bodyshop poor repair', 'Bodyshop related complain', 'Service Quality', 'Wrong diagnosis', 'Accessories Related'],
        'Steering' => ['Steering Vibration While Running'],
        'Suspension' => ['Noise- Rear Suspension', 'Vehicle Unstable At High Speeds', 'Stab bar / Stab bar link failure', 'LCA/UCA failure', 'Noise- Front Suspension'],
        'Third Party' => ['Insurance related', 'MRC', 'OEM Tyre / Battery / Infotainment', 'Road side assistance'],
        'Timeliness of Service' => ['Timeliness of Service'],
        'Transmission' => ['Hard Shifting', 'Gear Clashing/Crashing'],
        'Warranty/Extended Warranty' => ['Dealer denying warranty within warranty / EW period'],
        'Wheels & Tyres' => ['Tyre failure', 'Incorrect TPMS Warning', 'Noise- Tyre'],
    ];

    /** value => [the sheet's spelling …] (spellings the letters-only match cannot join, typos corrected) */
    private const SYNONYMS = [
        'Non Genuine Accessories / Modification' => ['Non Genuine Accessory / Modification'],
        'All Job Not Done' => ['All Jobs not done'],
        'Vehicle not ready on committed date / time' => ['Vehcile not ready on committed date / time'],
        'Cost Expectation - FOC / Parts / Labour' => ['Cost Expectation- FOC / Part / Labour'],
        'Vehicle Damaged During Service' => ['Vehicle damage during service'],
        'Items missed from Vehicle' => ['Item missed from vehicle'],
        'Stab bar / Stab bar link failure' => ['Stab bar/Satb bar link failure'],
        'OEM Tyre / Battery / Infotainment' => ['OEM Tyre / Battery / Infotainement'],
        'ID / Digital / Documentation' => ['IT/ Digital / Documentation'],
        'Accessories Related' => ['Accessory related'],
    ];

    public function up(): void
    {
        $this->columns();
        if (! Schema::hasTable('xlr8_utils_keyword_master') || ! Schema::hasTable('xlr8_utils_keyvalue')) {
            return;
        }
        if (! DB::table('xlr8_utils_keyword_master')->where('code', self::NEW)->exists()) {
            $updated = DB::table('xlr8_utils_keyword_master')->where('code', self::OLD)->update(['code' => self::NEW,
                'keyword' => 'Service Concern Description', 'updated_at' => now(),
                'description' => 'Service concern tree, level 3 — Concern Description by CXH; parent = secondary (DEC-303, DEC-305)']);
            if ($updated === 0) {
                DB::table('xlr8_utils_keyword_master')->insert(['code' => self::NEW, 'keyword' => 'Service Concern Description',
                    'description' => 'Service concern tree, level 3 — Concern Description by CXH; parent = secondary (DEC-305)',
                    'is_recursive' => 0, 'status' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $notDescriptions = array_map(fn (string $v) => self::code($v), self::NOT_DESCRIPTIONS);
        DB::table('xlr8_utils_keyvalue')->where('keyword_code', self::OLD)->whereIn('code', $notDescriptions)->delete();
        DB::table('xlr8_utils_keyvalue')->where('keyword_code', self::OLD)->update(['keyword_code' => self::NEW, 'updated_at' => now()]);
        if (Schema::hasTable('xlr8_utils_synonyms')) {
            DB::table('xlr8_utils_synonyms')->where('entity_type', self::OLD)->whereIn('canonical', $notDescriptions)->delete();
            DB::table('xlr8_utils_synonyms')->where('entity_type', self::OLD)->update(['entity_type' => self::NEW, 'updated_at' => now()]);
        }

        foreach (self::DESCRIPTIONS as $secondary => $descriptions) {
            $parentId = $this->find('SVC_CONCERN_SECONDARY', $secondary)?->id;
            if ($parentId === null) {
                continue;   // the DEC-304 tree migration adds every secondary first
            }
            foreach ($descriptions as $description) {
                $this->value($description, (int) $parentId);
            }
        }
        if (Schema::hasTable('xlr8_utils_synonyms')) {
            foreach (self::SYNONYMS as $canonical => $spellings) {
                $code = $this->find(self::NEW, $canonical)?->code;
                foreach ($code === null ? [] : $spellings as $spelling) {
                    if (! DB::table('xlr8_utils_synonyms')->where('entity_type', self::NEW)->where('synonym', $spelling)->exists()) {
                        DB::table('xlr8_utils_synonyms')->insert(['entity_type' => self::NEW, 'canonical' => $code, 'synonym' => $spelling,
                            'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
                    }
                }
            }
        }
        $this->forget();
    }

    /**
     * The keyword goes back to `SVC_CONCERN_CAUSE` and the columns to `cxh_cause_code` / `concern_description_by_cxh`;
     * the descriptions added here stay (they may carry codes), the 14 removed causes are not restored.
     */
    public function down(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            if (! Schema::hasColumn(self::TABLE, 'cxh_cause_code')) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->string('cxh_cause_code', 150)->nullable());
            }
            if (! Schema::hasColumn(self::TABLE, 'concern_description_by_cxh')) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->text('concern_description_by_cxh')->nullable());
            }
            foreach (['cxh_description_code', 'cxh_cause'] as $column) {
                if (Schema::hasColumn(self::TABLE, $column)) {
                    Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn($column));
                }
            }
        }
        if (Schema::hasTable('xlr8_utils_keyvalue')) {
            DB::table('xlr8_utils_keyword_master')->where('code', self::NEW)->update(['code' => self::OLD, 'keyword' => 'Service Concern Cause', 'updated_at' => now()]);
            DB::table('xlr8_utils_keyvalue')->where('keyword_code', self::NEW)->update(['keyword_code' => self::OLD, 'updated_at' => now()]);
            if (Schema::hasTable('xlr8_utils_synonyms')) {
                DB::table('xlr8_utils_synonyms')->where('entity_type', self::NEW)->update(['entity_type' => self::OLD, 'updated_at' => now()]);
            }
            $this->forget();
        }
    }

    /** `cxh_description_code` + `cxh_cause` in; the empty `cxh_cause_code` / `concern_description_by_cxh` out. */
    private function columns(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        if (! Schema::hasColumn(self::TABLE, 'cxh_description_code')) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->string('cxh_description_code', 150)->nullable());
        }
        if (! Schema::hasColumn(self::TABLE, 'cxh_cause')) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->text('cxh_cause')->nullable());
        }
        foreach (['cxh_cause_code', 'concern_description_by_cxh'] as $column) {
            if (Schema::hasColumn(self::TABLE, $column) && ! DB::table(self::TABLE)->whereNotNull($column)->where($column, '<>', '')->exists()) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }

    /** A value of a keyword whose letters and digits equal $value's, or null. */
    private function find(string $keyword, string $value): ?object
    {
        $norm = fn (string $v): string => (string) preg_replace('/[^a-z0-9]+/', '', mb_strtolower($v));

        return DB::table('xlr8_utils_keyvalue')->where('keyword_code', $keyword)->whereNull('deleted_at')->get()
            ->first(fn ($r) => $norm((string) $r->value) === $norm($value));
    }

    /** Add a description under $parentId (an existing one only gets the parent). */
    private function value(string $value, int $parentId): void
    {
        $row = $this->find(self::NEW, $value);
        if ($row === null) {
            $code = self::code($value);
            DB::table('xlr8_utils_keyvalue')->insert(['keyword_code' => self::NEW, 'code' => $code, 'key' => $code, 'value' => $value,
                'parent_id' => (string) $parentId, 'status' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);

            return;
        }
        $ids = array_values(array_filter(array_map('trim', explode(',', (string) $row->parent_id)), fn ($id) => $id !== ''));
        if (! in_array((string) $parentId, $ids, true)) {
            $ids[] = (string) $parentId;
            DB::table('xlr8_utils_keyvalue')->where('id', $row->id)->update(['parent_id' => implode(',', $ids), 'updated_at' => now()]);
        }
    }

    private static function code(string $value): string
    {
        return substr(trim((string) preg_replace('/[^A-Z0-9]+/', '_', mb_strtoupper($value)), '_'), 0, 150);
    }

    private function forget(): void
    {
        foreach (['SVC_CONCERN_SECONDARY', self::OLD, self::NEW] as $keyword) {
            KeywordValueService::clearCache($keyword);
        }
        app(SynonymService::class)->forgetCache();
        OrgService::forgetCaches();
    }
};
