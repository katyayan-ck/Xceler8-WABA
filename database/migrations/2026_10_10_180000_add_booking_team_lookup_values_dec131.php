<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-131: lookup values the Sales team build (dev/krishan) reads that `xlrm` did not have — 13 keyword headers and 44
 * values, copied from their database (`docs/db-updated-booking/xlr8.sql`). RTO_TRADE_USED takes their codes (owner
 * 10-10; nothing references the old label-style codes).
 *
 * - Only missing rows are inserted (keyword code / value code already present → skipped), so it is safe to re-run and
 *   a no-op on their database.
 * - The two ENQ_SOURCE values under the Digital enquiry type get the id of ENQ_TYPE · DIGITAL in this database.
 * - Written with the query builder like every data migration (migrations must not depend on models, DEC-093).
 * - down() removes only the rows inserted here (found by keyword / code) and restores the RTO codes.
 */
return new class extends Migration
{
    /** @var list<array{0: string, 1: string}> keyword code, keyword name */
    private const KEYWORDS = [
        ['FIN_MODE', 'Finance Mode'],
        ['CARE_OF_TYPE', 'Care Of Type'],
        ['REFERRED_BY', 'Referred By'],
        ['INSURANCE_SOURCE', 'Insurance Source'],
        ['POLICY_TYPE', 'Policy Type'],
        ['REGISTRATION_TYPE', 'Registration Type'],
        ['REGISTRATION_NO_TYPE', 'Registration No Type'],
        ['INSTRUMENT_TYPE', 'Instrument Type'],
        ['PAYOUT_CATEGORY', 'Payout Category'],
        ['COL_TYPE', 'Collection Type'],
        ['PAYMENT_BOOKING_TYPE', 'Payment Booking Type'],
        ['VOUCHER_TYPE', 'Voucher Type'],
        ['SALE_TYPE', 'Sale Type'],
    ];

    /** @var list<array{0: string, 1: string, 2: string, 3: bool}> keyword code, value code, value, under ENQ_TYPE · DIGITAL */
    private const VALUES = [
        ['ENQ_SOURCE', 'M2ALL', 'M2All', true],
        ['ENQ_SOURCE', 'VQUALIFY', 'VQualify', true],
        ['FIN_MODE', 'IN_HOUSE', 'In-house', false],
        ['FIN_MODE', 'CASH', 'Cash', false],
        ['FIN_MODE', 'CUSTOMER_SELF', 'Customer Self', false],
        ['FIN_MODE', 'YET_TO_DECIDE', 'Yet To Decide', false],
        ['FIN_MODE', 'PURCHASE_PLAN_CANCELLED', 'Purchase Plan Cancelled', false],
        ['CARE_OF_TYPE', '1', 'Son of', false],
        ['CARE_OF_TYPE', '2', 'Daughter of', false],
        ['CARE_OF_TYPE', '3', 'Married to', false],
        ['CARE_OF_TYPE', '4', 'Guardian Name', false],
        ['REFERRED_BY', 'CUSTOMER', 'Customer', false],
        ['REFERRED_BY', 'TEAM_MEMBER', 'Team Member', false],
        ['REFERRED_BY', 'PROMOTER', 'Promoter', false],
        ['INSURANCE_SOURCE', 'DEALER_OEM_PORTAL', 'By Dealer (OEM Portal)', false],
        ['INSURANCE_SOURCE', 'DEALER_AGENCY', 'By Dealer (Agency)', false],
        ['INSURANCE_SOURCE', 'OWNER_SELF', 'By Owner (Self)', false],
        ['POLICY_TYPE', 'STANDARD', 'Standard', false],
        ['POLICY_TYPE', 'NIL_DEP', 'Nil Dep', false],
        ['POLICY_TYPE', 'BASE', 'Base(Nil Dep + Consumables)', false],
        ['POLICY_TYPE', 'HIGHER', 'Higher(Nil Dep + Consumables + Add Ons)', false],
        ['REGISTRATION_TYPE', 'EXEMPTED', 'Exempted (Reg & Hypo Fee Only)', false],
        ['REGISTRATION_TYPE', 'TRC_ONLY', 'TRC Only', false],
        ['REGISTRATION_TYPE', 'TAX_ONLY', 'Tax Only', false],
        ['REGISTRATION_TYPE', 'TRC_TAX', 'TRC + Tax', false],
        ['REGISTRATION_NO_TYPE', 'REGULAR', 'Regular', false],
        ['REGISTRATION_NO_TYPE', 'BH', 'BH', false],
        ['REGISTRATION_NO_TYPE', 'SPECIAL', 'Special', false],
        ['INSTRUMENT_TYPE', 'FINANCIER_PAYMENT', 'Financier Payment', false],
        ['INSTRUMENT_TYPE', 'DELIVERY_ORDER', 'Delivery Order', false],
        ['INSTRUMENT_TYPE', 'SANCTION_LETTER', 'Sanction Letter', false],
        ['INSTRUMENT_TYPE', 'MAIL_COMMUNICATION', 'Mail Communication', false],
        ['INSTRUMENT_TYPE', 'WHATSAPP_COMMUNICATION', 'Whatsapp Communication', false],
        ['INSTRUMENT_TYPE', 'BANKER_CHEQUE', 'Banker Cheque', false],
        ['INSTRUMENT_TYPE', 'DEMAND_DRAFT', 'Demand Draft', false],
        ['INSTRUMENT_TYPE', 'CUSTOMER_CHEQUE', 'Customer Cheque', false],
        ['PAYOUT_CATEGORY', 'PAYOUT', 'Payout', false],
        ['PAYOUT_CATEGORY', 'NO_PAYOUT', 'No Payout', false],
        ['PAYOUT_CATEGORY', 'CASH', 'Cash', false],
        ['COL_TYPE', 'RECEIPT', 'Receipt', false],
        ['COL_TYPE', 'FIELD_SALES', 'Field (Sales)', false],
        ['COL_TYPE', 'FIELD_DSA', 'Field (DSA)', false],
        ['SALE_TYPE', 'WITHIN_STATE', 'Within state', false],
        ['SALE_TYPE', 'OUTSIDE_STATE', 'Outside state', false],
    ];

    /** RTO_TRADE_USED: old code (the label) → their code. */
    private const RTO_CODES = [
        'BKN AD USER 1 (RJ0730024TC)' => 'BKN_AD_USER_1',
        'BKN AD USER 2 (RJ0730024TC)' => 'BKN_AD_USER_2',
        'BKN AD USER 3 (RJ0730024TC)' => 'BKN_AD_USER_3',
        'SUJ AD (RJ44C0012TC)' => 'SUJ_AD',
        'BKN LMM L5 (RJ07C0056TC)' => 'BKN_LMM_L5',
        'BKN LMM L3 (RJ07TC0322)' => 'BKN_LMM_L3',
    ];

    private const MARK = 'DEC-131';

    public function up(): void
    {
        if (! Schema::hasTable('xlr8_utils_keyword_master') || ! Schema::hasTable('xlr8_utils_keyvalue')) {
            return;
        }
        $now = now();

        DB::transaction(function () use ($now) {
            foreach (self::KEYWORDS as [$code, $name]) {
                if (! DB::table('xlr8_utils_keyword_master')->where('code', $code)->exists()) {
                    DB::table('xlr8_utils_keyword_master')->insert([
                        'code' => $code, 'keyword' => $name, 'description' => $name, 'details' => self::MARK,
                        'is_recursive' => 0, 'status' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }

            $digital = DB::table('xlr8_utils_keyvalue')->where('keyword_code', 'ENQ_TYPE')->where('code', 'DIGITAL')
                ->whereNull('deleted_at')->value('id');
            foreach (self::VALUES as [$keyword, $code, $value, $underDigital]) {
                if (DB::table('xlr8_utils_keyvalue')->where('keyword_code', $keyword)->where('code', $code)->exists()) {
                    continue;
                }
                DB::table('xlr8_utils_keyvalue')->insert([
                    'keyword_code' => $keyword, 'code' => $code, 'value' => $value, 'details' => self::MARK,
                    'parent_id' => $underDigital && $digital ? (string) $digital : null, 'level' => 0,
                    'status' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            foreach (self::RTO_CODES as $old => $new) {
                $taken = DB::table('xlr8_utils_keyvalue')->where('keyword_code', 'RTO_TRADE_USED')->where('code', $new)->exists();
                if (! $taken) {
                    DB::table('xlr8_utils_keyvalue')->where('keyword_code', 'RTO_TRADE_USED')->where('code', $old)
                        ->update(['code' => $new, 'updated_at' => $now]);
                }
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('xlr8_utils_keyvalue')) {
            return;
        }
        DB::transaction(function () {
            // first the rows inserted here, then the RTO codes (the unique keyword / code index allows only this order)
            DB::table('xlr8_utils_keyvalue')->where('details', self::MARK)->delete();
            DB::table('xlr8_utils_keyword_master')->where('details', self::MARK)->delete();
            foreach (self::RTO_CODES as $old => $new) {
                if (! DB::table('xlr8_utils_keyvalue')->where('keyword_code', 'RTO_TRADE_USED')->where('code', $old)->exists()) {
                    DB::table('xlr8_utils_keyvalue')->where('keyword_code', 'RTO_TRADE_USED')->where('code', $new)->update(['code' => $old]);
                }
            }
        });
    }
};
