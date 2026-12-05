<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DEC-170 (owner 16-10-2026, to-do 2.8): the legacy booking / finance / insurance models were renamed. Polymorphic
 * columns store the class name, so every stored old name is rewritten to the new one (audit log, booking history,
 * documents, media, notifications, tasks, tickets, comms …). `down()` writes the old names back.
 *
 * Written with the query builder like every data migration (migrations must not depend on models, DEC-093). The class
 * names are plain strings here on purpose: the old classes no longer exist.
 */
return new class extends Migration
{
    private const NS = 'App\\Models\\Module\\';

    /** @var array<string, string> old class (after the namespace) => new class */
    private const RENAMES = [
        'Booking\\Bookingamount' => 'Booking\\BookingAmount',
        'Booking\\Xl_Refunds' => 'Booking\\BookingRefund',
        'Booking\\XlRtoRules' => 'Booking\\BookingRtoRule',
        'Booking\\XlRto' => 'Booking\\BookingRto',
        'Booking\\XlDelivery' => 'Booking\\BookingDelivery',
        'Booking\\XExchange' => 'Booking\\BookingExchange',
        'Booking\\XlFinancier' => 'Booking\\Financier',
        'Booking\\Xl_DSA_Master' => 'Booking\\Dsa',
        'Finance\\XFinance' => 'Finance\\BookingFinance',
        'Finance\\FinancerStatement' => 'Finance\\FinancierStatement',
        'Insurance\\XlInsurance' => 'Insurance\\BookingInsurance',
        'Insurance\\XlInsurer' => 'Insurance\\Insurer',
    ];

    /** The legacy misspelling found in the audit log (BUG-196) — up only. */
    private const EXTRA_UP = ['Insurance\\Xlinsurer' => 'Insurance\\Insurer'];

    /** @var list<array{0: string, 1: string}> table, column holding a class name */
    private const COLUMNS = [
        ['audits', 'auditable_type'],
        ['media', 'model_type'],
        ['xlr8_utils_comm_master', 'entityable_type'],
        ['xlr8_utils_docs_document', 'documentable_type'],
        ['xlr8_utils_noty_alert', 'reference_type'],
        ['xlr8_utils_noty_notification', 'reference_type'],
        ['xlr8_utils_noty_dispatch', 'ref_type'],
        ['xlr8_utils_task', 'ref_type'],
        ['xlr8_utils_ticket', 'ref_type'],
        ['xlr8_comm_call', 'ref_type'],
        ['xlr8_comm_outbox', 'ref_type'],
        ['xlr8_comm_wa_thread', 'ref_type'],
        ['xlr8_approval_request', 'source_type'],
        ['xlr8_booking_refund', 'entity_type'],
        ['xlr8_crm_feedback', 'subject_type'],
        ['xlr8_iam_model_has_permissions', 'model_type'],
        ['xlr8_iam_model_has_roles', 'model_type'],
    ];

    public function up(): void
    {
        $this->rewrite(self::RENAMES + self::EXTRA_UP);
    }

    public function down(): void
    {
        $this->rewrite(array_flip(self::RENAMES));
    }

    /** @param  array<string, string>  $map  old => new, both after the namespace */
    private function rewrite(array $map): void
    {
        foreach (self::COLUMNS as [$table, $column]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }
            foreach ($map as $from => $to) {
                DB::table($table)->where($column, self::NS.$from)->update([$column => self::NS.$to]);
            }
        }
    }
};
