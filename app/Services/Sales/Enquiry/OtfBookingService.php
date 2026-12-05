<?php

declare(strict_types=1);

namespace App\Services\Sales\Enquiry;

use App\Models\CRM\OtfBooking;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;

/**
 * OEM order-taking-form bookings imported into CRM (`xlr8_crm_booking`, the enquiry import's Booking sheet) — their only
 * write path (DEC-177 / DEC-180). Not the dealership booking (`xlr8_booking_master`). The fields are the table's
 * columns; the import saves through `importLeniently()` (format, never reject).
 *
 *   [$row, $warnings] = app(OtfBookingService::class)->importLeniently(['booking_number' => 'BK-1', 'booking_date' => '2026-10-01', …]);
 *
 * @extends EntityService<OtfBooking>
 */
final class OtfBookingService extends EntityService
{
    protected function model(): string
    {
        return OtfBooking::class;
    }

    protected function naturalKey(): array
    {
        return ['booking_number'];
    }

    /** Field definitions of an OTF booking row (the live columns). */
    public function fields(): array
    {
        return [
            Field::text('booking_number', 50)->label('Booking Number')->required(),
            Field::date('booking_date')->label('Booking Date')->required(),
            Field::text('x8_booking_no', 50)->label('Booking No'),
            Field::text('x8_quotation_no', 50)->label('Quotation No'),
            Field::text('x8_enq_no', 50)->label('Enquiry No'),
            Field::text('sc_mile_id', 50)->label('SC Mile ID'),
            Field::text('status', 50)->label('Booking Status')->required(),
            Field::date('cancellation_date')->label('Cancellation Date'),
            Field::text('oem_code', 50)->label('OEM Model Code')->required(),
            Field::text('customer_code', 50)->label('Customer Code')->required(),
            Field::name('customer_name', 100)->label('Customer Name')->required(),
            Field::text('customer_address', 500)->label('Customer Address')->required(),
            Field::text('customer_city', 50)->label('City'),
            Field::text('customer_tehsil', 50)->label('Tehsil'),
            Field::text('customer_district', 50)->label('District'),
            Field::make('customer_pan')->label('PAN')->transform('trim', 'uppercase')->rules('string', 'max:50'),
            Field::make('customer_tan')->label('TAN')->transform('trim', 'uppercase')->rules('string', 'max:50'),
            Field::text('customer_aadhar', 50)->label('Aadhaar'),
            Field::text('invoice_no', 50)->label('Invoice No'),
            Field::text('evaluation_no', 50)->label('Evaluation ID'),
            Field::text('so_no', 50)->label('SO Number'),
            Field::text('otf_no', 50)->label('OTF Number'),
            Field::integer('is_active')->label('Active')->default(1),
        ];
    }
}
