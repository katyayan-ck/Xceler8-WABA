<?php

declare(strict_types=1);

namespace App\Services\Sales\Booking\Records;

use App\Models\Module\Booking\BookingRto;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;

/**
 * Booking RTO rows (`xlr8_booking_rto`) — their only write path (DEC-177, to-do 1.61, BT-093). The booking workflow services
 * (`App\Services\Sales\Booking\Booking*Service`) keep the business rules and call this service to save: `save($model)`
 * after setting attributes, or `create()` / `update()` / `upsert()`.
 *
 * The fields are the live columns with the checks MySQL strict mode already applied (length, number, date), values
 * trimmed, and a blank kept as '' (the legacy code and lists compare with ''); NOT NULL columns without a default get
 * '' / 0 so a save that worked before still works. No new required field — the workflow services validate their forms.
 *
 * @extends EntityService<BookingRto>
 */
final class RtoRecordService extends EntityService
{
    protected function model(): string
    {
        return BookingRto::class;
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
            Field::make('bid')->rules('numeric'),
            Field::make('trade_used')->rules('numeric'),
            Field::make('sale_type')->rules('numeric'),
            Field::make('permit')->rules('numeric'),
            Field::make('body_type')->rules('numeric'),
            Field::make('rgn_type')->rules('numeric'),
            Field::make('rgn_no_type')->rules('numeric'),
            $text('trc_no', 50),
            $text('trc_payment_no', 50),
            Field::make('trc_amount')->rules('numeric'),
            Field::make('trc_trans_date')->rules('date'),
            $text('app_no', 50),
            Field::make('tax_amount')->rules('numeric'),
            Field::make('tax_trans_date')->rules('date'),
            $text('tax_payment_bank_ref_no', 50),
            $text('dms_otf', 100),
            $text('customer_name', 150),   // DEC-221: as the RTO Manual tab gives them (also for an entry without a booking)
            $text('model_name', 150),
            $text('variant_name', 150),
            $text('chassis_no', 20),
            $text('hsrp_location', 10),
            Field::make('order_date')->rules('date'),
            $text('hsrp_front_lasercode', 50),
            $text('hsrp_rear_lasercode', 50),
            $text('prod_status', 50),   // DEC-221: widened from 10
            $text('recieving_status', 50),
            Field::make('dispatch_date')->rules('date'),
            Field::make('order_delivery_date')->rules('date'),
            Field::make('affixation_date')->rules('date'),
            Field::make('pendat_id')->rules('numeric'),
            $text('purpose', 100),   // DEC-221: an RTO_PURPOSE keyword code
            $text('pending_at', 150),   // DEC-221: an RTO_PENDING_AT keyword code
            $text('vh_rgn_no', 50),
            Field::make('status')->rules('numeric'),
            Field::make('created_by')->rules('numeric'),
            Field::make('updated_by')->rules('numeric'),
            Field::make('deleted_by')->rules('numeric'),
        ];
    }
}
