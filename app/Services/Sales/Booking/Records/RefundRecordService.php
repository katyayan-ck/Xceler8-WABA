<?php

declare(strict_types=1);

namespace App\Services\Sales\Booking\Records;

use App\Models\Module\Booking\BookingRefund;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;

/**
 * Booking refund requests (`xlr8_booking_refund`) — their only write path (DEC-177, to-do 1.61, BT-093). The booking workflow services
 * (`App\Services\Sales\Booking\Booking*Service`) keep the business rules and call this service to save: `save($model)`
 * after setting attributes, or `create()` / `update()` / `upsert()`.
 *
 * The fields are the live columns with the checks MySQL strict mode already applied (length, number, date), values
 * trimmed, and a blank kept as '' (the legacy code and lists compare with ''); NOT NULL columns without a default get
 * '' / 0 so a save that worked before still works. No new required field — the workflow services validate their forms.
 *
 * @extends EntityService<BookingRefund>
 */
final class RefundRecordService extends EntityService
{
    protected function model(): string
    {
        return BookingRefund::class;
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
            $text('entity_type', 25)->default(''),
            $text('entity_id', 15)->default(''),
            Field::make('person_id')->rules('numeric'),
            $text('bank_name', 25)->default(''),
            $text('branch_name', 35)->default(''),
            $text('account_type', 15)->default(''),
            $text('account_number', 20)->default(''),
            $text('holder_name', 50)->default(''),
            $text('ifsc_code', 15)->default(''),
            Field::make('req_date')->rules('date'),
            $text('req_by', 10)->default(''),
            Field::make('ref_date')->rules('date'),
            $text('ref_by', 10),
            $text('transaction_details', 50),
            $text('mode', 25),
            $text('amount', 10),
            $text('details', 250),
            $longText('remark'),
            Field::make('status')->rules('numeric'),
            Field::make('created_by')->rules('numeric'),
            Field::make('updated_by')->rules('numeric'),
            Field::make('deleted_by')->rules('numeric'),
        ];
    }
}
