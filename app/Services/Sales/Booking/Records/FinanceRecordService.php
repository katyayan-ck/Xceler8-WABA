<?php

declare(strict_types=1);

namespace App\Services\Sales\Booking\Records;

use App\Models\Module\Finance\BookingFinance;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;

/**
 * Booking / enquiry finance rows (`xlr8_booking_finance`) — their only write path (DEC-177, to-do 1.61, BT-093). The booking workflow services
 * (`App\Services\Sales\Booking\Booking*Service`) keep the business rules and call this service to save: `save($model)`
 * after setting attributes, or `create()` / `update()` / `upsert()`.
 *
 * The fields are the live columns with the checks MySQL strict mode already applied (length, number, date), values
 * trimmed, and a blank kept as '' (the legacy code and lists compare with ''); NOT NULL columns without a default get
 * '' / 0 so a save that worked before still works. No new required field — the workflow services validate their forms.
 *
 * @extends EntityService<BookingFinance>
 */
final class FinanceRecordService extends EntityService
{
    protected function model(): string
    {
        return BookingFinance::class;
    }

    protected function naturalKey(): array
    {
        return ['bid'];
    }

    /** Field definitions (the live columns of the table). */
    public function fields(): array
    {
        $text = fn (string $name, int $max) => Field::text($name, $max)->keepBlank();
        $longText = fn (string $name) => Field::make($name)->transform('trim')->rules('string')->keepBlank();

        return [
            $text('enq_no', 100),
            Field::make('bid')->rules('numeric'),
            $text('vh_id', 50),
            $text('fin_mode', 50),
            Field::make('financier')->rules('numeric'),
            $text('loan_status', 15),
            Field::make('verification_status')->rules('numeric')->default(0),
            Field::make('case_status')->rules('numeric')->default(0),
            Field::make('case_lost_reason')->rules('numeric'),
            Field::make('instrument_type')->rules('numeric'),
            $text('instrument_ref_no', 50),
            Field::make('loan_amount')->rules('numeric'),
            Field::make('margin')->rules('numeric'),
            Field::make('file_charge')->rules('numeric'),
            Field::make('subvention_amount')->rules('numeric'),
            Field::make('fin_loan_amount')->rules('numeric'),
            Field::make('payout_category')->rules('numeric'),
            Field::make('nopayout_reason')->rules('numeric'),
            Field::make('expected_payout_pct')->rules('numeric'),
            Field::make('gst_included')->rules('numeric'),
            $text('inv1_no', 100),
            $text('inv1_name', 100),
            Field::make('inv1_prov_gst')->rules('numeric'),
            $text('inv2_no', 100),
            $text('inv2_name', 100),
            Field::make('inv2_prov_gst')->rules('numeric'),
            Field::make('consideration_no_gst')->rules('numeric'),
            Field::make('difference')->rules('numeric'),
            Field::make('status')->rules('numeric'),
            Field::make('created_by')->rules('numeric'),
            Field::make('updated_by')->rules('numeric'),
            Field::make('deleted_by')->rules('numeric'),
        ];
    }
}
