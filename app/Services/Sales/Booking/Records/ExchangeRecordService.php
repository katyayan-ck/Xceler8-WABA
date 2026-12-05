<?php

declare(strict_types=1);

namespace App\Services\Sales\Booking\Records;

use App\Models\Module\Booking\BookingExchange;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;

/**
 * Booking exchange rows (`xlr8_booking_exchange`) — their only write path (DEC-177, to-do 1.61, BT-093). The booking workflow services
 * (`App\Services\Sales\Booking\Booking*Service`) keep the business rules and call this service to save: `save($model)`
 * after setting attributes, or `create()` / `update()` / `upsert()`.
 *
 * The fields are the live columns with the checks MySQL strict mode already applied (length, number, date), values
 * trimmed, and a blank kept as '' (the legacy code and lists compare with ''); NOT NULL columns without a default get
 * '' / 0 so a save that worked before still works. No new required field — the workflow services validate their forms.
 *
 * @extends EntityService<BookingExchange>
 */
final class ExchangeRecordService extends EntityService
{
    protected function model(): string
    {
        return BookingExchange::class;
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
            Field::make('bid')->rules('numeric')->default(0),
            Field::make('vh_id')->rules('numeric')->default(0),
            $text('purchase_type', 20)->default(''),
            Field::make('verification_status')->rules('numeric')->default(0),
            Field::make('case_status')->rules('numeric')->default(0),
            Field::make('status')->rules('numeric'),
            Field::make('created_by')->rules('numeric'),
            Field::make('updated_by')->rules('numeric'),
            Field::make('deleted_by')->rules('numeric'),
        ];
    }
}
