<?php

declare(strict_types=1);

namespace App\Services\Sales\Booking\Records;

use App\Models\Module\Booking\BookingAmount;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;

/**
 * Booking amounts — receipts, journal vouchers, payments (`xlr8_booking_amount`) — their only write path (DEC-177, to-do 1.61, BT-093). The booking workflow services
 * (`App\Services\Sales\Booking\Booking*Service`) keep the business rules and call this service to save: `save($model)`
 * after setting attributes, or `create()` / `update()` / `upsert()`.
 *
 * The fields are the live columns with the checks MySQL strict mode already applied (length, number, date), values
 * trimmed, and a blank kept as '' (the legacy code and lists compare with ''); NOT NULL columns without a default get
 * '' / 0 so a save that worked before still works. No new required field — the workflow services validate their forms.
 *
 * @extends EntityService<BookingAmount>
 */
final class AmountRecordService extends EntityService
{
    protected function model(): string
    {
        return BookingAmount::class;
    }

    protected function naturalKey(): array
    {
        return ['id'];
    }

    /** Field definitions (the live columns of the table). */
    public function fields(): array
    {
        $text = fn (string $name, int $max) => Field::text($name, $max)->keepBlank();
        $longText = fn (string $name) => Field::make($name)->transform('trim')->rules('string')->keepBlank();

        return [
            Field::make('bid')->rules('numeric'),
            Field::make('enq_id')->rules('numeric'),
            Field::make('date')->rules('date'),
            Field::make('type')->rules('numeric'),
            $text('type_number', 100),
            Field::make('jv_cat')->rules('numeric'),
            $text('account_of', 50),
            $text('mode', 100),
            $text('amount', 100),
            Field::make('trans_date')->rules('date'),
            $text('trans_no', 50),
            $text('instrument_no', 50),
            $text('bank', 50),
            $text('hypo', 50),
            $text('chassis_no', 50),
            $text('vh_rgn_no', 50),
            $text('otf_no', 50),
            $text('inv_no', 50),
            $text('location', 25),
            $text('name', 100),
            Field::make('care_of_type')->rules('numeric'),
            $text('care_of', 100),
            $text('address', 500),
            $text('mobile', 10),
            $text('alternate_mobile', 10),
            $text('used_model', 100),
            $text('used_rgn_no', 100),
            $text('from_dept', 100),
            $text('to_dept', 100),
            $text('exist_receipt_no', 100),
            $text('party_name', 100),
            $text('remarks', 150),
            Field::make('status')->rules('numeric'),
            Field::make('created_by')->rules('numeric'),
            Field::make('updated_by')->rules('numeric'),
            Field::make('deleted_by')->rules('numeric'),
        ];
    }
}
