<?php

use App\Services\KeywordValueService;
use App\Services\OrgService;
use App\Services\Utils\SynonymService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-298 (owner 20-11: "take the rules sheet … and save its data inside the utilities … with the parents id … so that
 * we can get a drill down"; loaded once, maintained on Utilities → Keyword master afterwards): the concern keywords.
 *
 *  - CONCERN_TYPE → CONCERN_PRIMARY → CONCERN_SECONDARY → CONCERN_TERTIARY, each value's `parent_id` = its parents' ids,
 *    comma-separated (a secondary under two primaries — Accessory Related — holds both), as enquiry source / sub-source;
 *    the Rules tab of `Pre & Post Concern Dump.xlsx` with its typos corrected (owner 20-11); its "NA" tertiary is no value.
 *  - CONCERN_DEALER_STATUS: the option list under the headers (one uniform list, owner 20-11).
 *  - Import-filled keywords (values added by the Concern Data import): CONCERN_CAUSE, CONCERN_STATUS, CONCERN_CCCF_SOURCE,
 *    CONCERN_DOC_STATUS, CONCERN_REOPEN, CONCERN_FOLLOWUP_MODE, ITC_INTERACTION_STATUS, ITC_INTERACTION_PURPOSE.
 *  - Synonyms (type = keyword code, canonical = value code): the OEM file's spellings of the tree's values.
 *
 * A value code is the value upper-cased with every other character run as "_" (the CRM Data import's rule).
 */
return new class extends Migration
{
    /** keyword code => [keyword name, description] */
    private const KEYWORDS = [
        'CONCERN_TYPE' => ['Concern Type', 'Concern screens: Dealer Handling / Non Dealer Handling — limits the Primary Description (DEC-298)'],
        'CONCERN_PRIMARY' => ['Concern Primary Description', 'Concern description tree, level 1; parent = Concern Type (DEC-298)'],
        'CONCERN_SECONDARY' => ['Concern Secondary Description', 'Concern description tree, level 2; parent = Primary Description (DEC-298)'],
        'CONCERN_TERTIARY' => ['Concern Tertiary Description', 'Concern description tree, level 3; parent = Secondary Description (DEC-298)'],
        'CONCERN_DEALER_STATUS' => ['Concern Dealer Status', 'Dealer Status on the Pre Sales, Post Sales and ITC concern screens (DEC-298)'],
        'CONCERN_CAUSE' => ['Concern Cause', 'Pre Sales Cause (4th Level) from the Concern Data import, no parent (DEC-298)'],
        'CONCERN_STATUS' => ['Concern Status', 'Concern Status from the Concern Data import (DEC-298)'],
        'CONCERN_CCCF_SOURCE' => ['Concern CCCF Source', 'Post Sales CCCF Source from the Concern Data import (DEC-298)'],
        'CONCERN_DOC_STATUS' => ['Concern Doc Status', 'Post Sales Doc Status from the Concern Data import (DEC-298)'],
        'CONCERN_REOPEN' => ['Concern Reopen', 'Post Sales CCCF Reopen Y/N from the Concern Data import (DEC-298)'],
        'CONCERN_FOLLOWUP_MODE' => ['Concern Follow-Up Mode', 'Post Sales Follow-Up Mode from the Concern Data import (DEC-298)'],
        'ITC_INTERACTION_STATUS' => ['ITC Interaction Status', 'ITC Interaction Status from the Concern Data import (DEC-298)'],
        'ITC_INTERACTION_PURPOSE' => ['ITC Interaction Purpose', 'ITC Interaction Purpose from the Concern Data import (DEC-298)'],
    ];

    private const TYPES = ['Dealer Handling', 'Non Dealer Handling'];

    /** primary => concern type */
    private const PRIMARY = ['Dealer Handling' => 'Dealer Handling', 'Customer Demand' => 'Non Dealer Handling', 'M&M Related' => 'Non Dealer Handling'];

    /** primary => [secondary => [tertiary …]] (the Rules tab, typos corrected) */
    private const TREE = [
        'Dealer Handling' => [
            'Accessory Related' => ['Accessory Fitment Quality', 'Dealer Stocking Issue'],
            'Dealer Facility' => ['Showroom Amenities / Cleanliness', 'IT / Digital Aids'],
            'Dealer Staff' => ['Staff Behaviour - Non Responsive', 'Staff Behaviour - Rude / Unprofessional', 'SC Untrained / Skill Gap', 'Vehicle Features Not Explained'],
            'Commercial' => ['Incorrect Booking Cancellation', 'Booking amount refund issues', 'Dealer Fund Issue', 'Finance / Scheme / Insurance query not resolved', 'Handling Charges', 'GST / TCS Reconciliation Issue'],
            'Delivery Process' => ['AdrenoX / Alexa / SW not Activated or Explained', 'Service Introduction not done', 'Home Charger Installation Assistance (EV)', 'Ceremonial Delivery not Done', 'Delay in delivery at Dealership', 'Vehicle installation not offered', 'Vehicle Condition and Cleanliness'],
            'Test Drive' => ['Test Drive distance and duration', 'Test Drive Vehicle Condition', 'Test drive given on other fuel / transmission type Vehicle', 'Test drive Vehicle not available as per promised time', 'Test Drive not given'],
            'Documentation' => ['Registration Process Delay by Dealership', 'Incorrect Vehicle / Customer Details', 'Owners Manual / Shield / RSA Related', 'Documentation delay by dealership'],
            'Commitment' => ['Overcharging / Forced Selling', 'Incorrect Delivery Date Committed', 'Deal Commitment not adhered', 'Exchange deal commitment Issue'],
        ],
        'Customer Demand' => [
            'Registration Process Delay by RTO' => [],
            'Customer Higher Expectation' => ['Additional Discount / Complimentary Gestures', 'Long Waiting Period', 'Booking Cancellation Charges'],
        ],
        'M&M Related' => [
            'Vehicle Availability' => ['Billing Delay from Plant / CPD Jump', 'Transit Damage or Delay / BBND', 'Feature / Component Missing'],
            'Accessory Related' => ['Accessory Quality from Plant', 'Accessory not available at M&M'],
            'Product' => ['Product Definition (NVH, Fit n Finish, Power, Panel, etc)', 'Product (Early Defect)'],
        ],
    ];

    private const DEALER_STATUS = ['Closed with Satisfaction', 'Closed with Dissatisfaction', 'Open', 'Converted to ITC', 'Transferred to Service Department'];

    /** keyword => [canonical value => [other spellings]] */
    private const SYNONYMS = [
        'CONCERN_PRIMARY' => ['M&M Related' => ['M And M Related']],
        'CONCERN_SECONDARY' => ['Customer Higher Expectation' => ['Customer Higher Expectations', 'Customer Higher Expecatation']],
        'CONCERN_TERTIARY' => [
            'Long Waiting Period' => ['Long Delivery Waiting period'],
            'Product Definition (NVH, Fit n Finish, Power, Panel, etc)' => ['Production Definition (NVH, FE, Fit and Finish, Power, Panel Gaps etc)', 'Product Defination (NVH, Fit n Finish, Power, Pannel, etc)'],
            'Showroom Amenities / Cleanliness' => ['Showroom Aminities / Cleaniness'],
            'GST / TCS Reconciliation Issue' => ['GST / TCS reconcilation Issue'],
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

        $types = [];
        foreach (self::TYPES as $value) {
            $types[$value] = $this->value('CONCERN_TYPE', $value, []);
        }
        $primaries = [];
        foreach (self::PRIMARY as $value => $type) {
            $primaries[$value] = $this->value('CONCERN_PRIMARY', $value, [$types[$type]]);
        }
        $secondaryParents = [];
        foreach (self::TREE as $primary => $secondaries) {
            foreach (array_keys($secondaries) as $secondary) {
                $secondaryParents[$secondary][] = $primaries[$primary];
            }
        }
        $secondaries = [];
        foreach ($secondaryParents as $secondary => $parents) {
            $secondaries[$secondary] = $this->value('CONCERN_SECONDARY', $secondary, $parents);
        }
        foreach (self::TREE as $children) {
            foreach ($children as $secondary => $tertiaries) {
                foreach ($tertiaries as $tertiary) {
                    $this->value('CONCERN_TERTIARY', $tertiary, [$secondaries[$secondary]]);
                }
            }
        }
        foreach (self::DEALER_STATUS as $value) {
            $this->value('CONCERN_DEALER_STATUS', $value, []);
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

    /** The value code: upper case, every other character run as "_" (ImportEnquiriesJob::generateKeyvalueCode). */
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
        OrgService::forgetCaches();   // the drill-down lists (keywordValueByParentCode) are org-cached
    }
};
