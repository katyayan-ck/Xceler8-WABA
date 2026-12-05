<?php

namespace App\Models\CRM;

use App\Models\BaseModel;
use App\Models\Traits\HasDataScope;
use App\Services\Sales\Enquiry\OtfLiveBookingService;

/**
 * The DMS live (pending) bookings — the CRM Data workbook's Live Booking sheet (`xlr8_crm_live_booking`, DEC-296): the
 * columns of `OtfBooking`, emptied and loaded again on every upload. Written only by `OtfLiveBookingService`. The
 * enquiry screens and the menu count keep reading `OtfBooking` (owner 20-11). Holds customer identifiers — never log
 * them. Scoped like `OtfBooking` (through `x8_booking_no` / `x8_enq_no`).
 *
 * @property int $id
 * @property ?string $booking_number
 * @property ?string $booking_date
 * @property ?string $status
 */
class OtfLiveBooking extends BaseModel
{
    use HasDataScope;

    protected string $entityService = OtfLiveBookingService::class;

    protected $table = 'xlr8_crm_live_booking';

    protected $fillable = [
        'x8_booking_no', 'x8_quotation_no', 'x8_enq_no', 'booking_number', 'booking_date', 'sc_mile_id', 'status',
        'cancellation_date', 'oem_code', 'customer_code', 'customer_name', 'customer_address', 'customer_city',
        'customer_tehsil', 'customer_district', 'customer_pan', 'customer_tan', 'customer_aadhar', 'invoice_no',
        'evaluation_no', 'so_no', 'otf_no', 'is_active',
    ];
}
