<?php

declare(strict_types=1);

namespace App\Services\Sales\Booking\Records;

use App\Models\Module\Booking\Booking;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;

/**
 * Bookings (`xlr8_booking_master`) — their only write path (DEC-177, to-do 1.61, BT-093). The booking workflow services
 * (`App\Services\Sales\Booking\Booking*Service`) keep the business rules and call this service to save: `save($model)`
 * after setting attributes, or `create()` / `update()` / `upsert()`.
 *
 * The fields are the live columns with the checks MySQL strict mode already applied (length, number, date), values
 * trimmed, and a blank kept as '' (the legacy code and lists compare with ''); NOT NULL columns without a default get
 * '' / 0 so a save that worked before still works. No new required field — the workflow services validate their forms.
 *
 * @extends EntityService<Booking>
 */
final class BookingRecordService extends EntityService
{
    protected function model(): string
    {
        return Booking::class;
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
            $text('enq_no', 50),
            Field::make('enquiry_id')->rules('numeric'),
            Field::make('quotation_id')->rules('numeric'),
            $text('b_type', 15),
            $text('b_cat', 10),
            $text('b_mode', 15),
            Field::make('col_type')->rules('numeric'),
            $text('col_by', 20),
            $text('sap_no', 10),
            $text('dms_no', 10),
            $text('b_source', 25),
            $text('dsa_id', 15),
            $text('online_bk_ref_no', 15),
            Field::make('booking_date')->rules('date'),
            $text('receipt_no', 25),
            Field::make('receipt_date')->rules('date'),
            Field::make('booking_amount')->rules('numeric'),
            $text('payment_mode', 100),
            $text('pan_no', 12),
            $text('adhar_no', 15),
            $text('gstn', 25),
            $text('dms_otf', 25),
            Field::make('order')->rules('numeric'),
            Field::make('otf_date')->rules('date'),
            $text('dms_so', 25),
            Field::make('cpd')->rules('date'),
            Field::make('mapped')->rules('numeric'),
            $text('chassis_no', 18),
            $text('del_type', 10),
            Field::make('del_date')->rules('date'),
            $text('inv_no', 15),
            Field::make('inv_date')->rules('date'),
            Field::make('votf_status')->rules('numeric'),
            $text('dealer_inv_no', 25),
            Field::make('dealer_inv_date')->rules('date'),
            Field::make('cancel_date')->rules('date'),
            Field::make('refund_request_date')->rules('date'),
            Field::make('refund_date')->rules('date'),
            Field::make('refund_rejection_date')->rules('date'),
            Field::make('dealer_status')->rules('numeric'),
            Field::make('pending')->rules('numeric'),
            $longText('pending_remark')->default(''),
            Field::make('retail')->rules('numeric'),
            Field::make('payout')->rules('numeric'),
            $text('status', 15),
            Field::make('created_by')->rules('numeric'),
            Field::make('updated_by')->rules('numeric'),
            Field::make('deleted_by')->rules('numeric'),
            Field::make('sale_type')->rules('numeric'),
            $text('body_type', 10),
            Field::make('final_data')->raw(),
            $text('votf_no', 100),
            $text('consultant', 50),
            $text('buyer_type', 50),
            $longText('accessories'),
            $text('segment_code', 50),
            $text('variant_code', 40),
            $text('model_code', 40),
            $text('sub_segment_code', 20),
            $text('location_code', 25),
            $text('branch_code', 25),
            $longText('remarks'),
        ];
    }
}
