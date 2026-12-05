<?php

namespace Tests\Concerns;

use App\Models\CRM\Enquiry;
use App\Models\Module\Booking\Booking;
use App\Models\Module\Booking\BookingRefund;
use App\Models\User;
use App\Services\IAM\DataScope\ScopeResolver;
use App\Services\IAM\UserScopeService;
use App\Services\Sales\Enquiry\EnquiryService;
use App\Services\Sales\Enquiry\OtfBookingService;
use Illuminate\Database\Eloquent\Model;

/**
 * Sales records a test makes for itself (DEC-220): the test copy is a copy of `xlrm`, which holds no enquiries, bookings
 * or receipts since the 19-10 reset — a test never relies on finding one there. Created inside the test's transaction.
 */
trait MakesSalesRecords
{
    /** An open enquiry through its entity service (DEC-180); `$fields` override the defaults. */
    protected function anEnquiry(array $fields = []): Enquiry
    {
        return app(EnquiryService::class)->create($fields + ['mobile' => '98'.random_int(10000000, 99999999), 'is_active' => 1]);
    }

    /** An OTF (DMS) booking row through its entity service; `$fields` override the defaults. */
    protected function anOtfBooking(array $fields = []): Model
    {
        return app(OtfBookingService::class)->create($fields + ['booking_number' => 'ZQOTF'.random_int(100000, 999999), 'booking_date' => now()->toDateString(),
            'status' => 'Open', 'oem_code' => 'ZQOEM', 'customer_code' => 'ZQC'.random_int(1000, 9999), 'customer_name' => 'Otf Customer',
            'customer_address' => 'Test Road']);
    }

    /** A booking row (data scope off, as numbering / duplicate checks do); `$attributes` override the defaults. */
    protected function aBooking(array $attributes = []): Booking
    {
        return Booking::withoutDataScope()->create($attributes + ['pending_remark' => '', 'booking_amount' => 10000, 'status' => 1]);
    }

    /** A refund request row of a booking (as the refund request screen writes it); `$attributes` override the defaults. */
    protected function aRefund(Booking $booking, array $attributes = []): BookingRefund
    {
        return BookingRefund::create($attributes + ['entity_type' => 'booking', 'entity_id' => $booking->id, 'bank_name' => 'TEST BANK',
            'branch_name' => 'Main', 'account_type' => 'savings', 'account_number' => '123456789012', 'holder_name' => 'Refund Holder',
            'ifsc_code' => 'HDFC0001234', 'req_date' => now()->format('Y-m-d'), 'req_by' => 1, 'amount' => 10000]);
    }

    /** A login limited to one branch (or another scope type) — the "scoped user" checks need one. */
    protected function aScopedUser(string $code = 'BKN', string $type = 'branch'): User
    {
        $user = User::create(['username' => 'scoped_'.uniqid(), 'password' => bcrypt('password'), 'user_type' => 'Emp', 'is_active' => 1]);
        app(UserScopeService::class)->grant($user->id, $type, $code);
        app(ScopeResolver::class)->flush();

        return $user->fresh();
    }
}
