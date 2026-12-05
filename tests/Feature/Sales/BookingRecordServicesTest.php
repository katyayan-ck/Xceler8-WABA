<?php

namespace Tests\Feature\Sales;

use App\Models\Module\Booking\Booking;
use App\Models\User;
use App\Services\Sales\Booking\Records\BookingRecordService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * The booking tables write through their record services (DEC-177, BT-093): `save($model)` after setting attributes
 * keeps the legacy behaviour — a blank stays '' (lists compare with ''), a JSON column is written once, a boolean is
 * 1 / 0 — and checks only what changed: a stored legacy value never blocks a save, a new value too long for its column is
 * a field error instead of a database error.
 */
class BookingRecordServicesTest extends TestCase
{
    use DatabaseTransactions;

    private BookingRecordService $bookings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::whereHas('roles', fn ($q) => $q->where('name', 'superadmin'))->firstOrFail(), 'backpack');
        $this->bookings = app(BookingRecordService::class);
    }

    private function booking(): Booking
    {
        $booking = new Booking;
        $booking->forceFill(['pending_remark' => '', 'booking_amount' => 0, 'status' => 1, 'col_type' => 1, 'dms_no' => '  ',
            'final_data' => ['vehicle' => ['oem_code' => 'X1']], 'retail' => true]);

        return $this->bookings->save($booking);
    }

    public function test_a_new_booking_keeps_blanks_json_and_booleans_as_before(): void
    {
        $booking = Booking::withoutGlobalScopes()->find($this->booking()->id);

        $this->assertSame('', $booking->getRawOriginal('dms_no'), 'a blank stays blank, not null');
        $this->assertSame('', $booking->getRawOriginal('pending_remark'));
        $this->assertSame(['vehicle' => ['oem_code' => 'X1']], json_decode((string) $booking->getRawOriginal('final_data'), true), 'JSON written once');
        $this->assertSame(1, (int) $booking->getRawOriginal('retail'));
    }

    public function test_only_changed_values_are_checked(): void
    {
        $booking = $this->booking();
        $booking->forceFill(['chassis_no' => str_repeat('C', 18)])->saveQuietly();   // arrange: a stored value

        $booking = Booking::withoutGlobalScopes()->find($booking->id);
        $booking->dms_no = 'DMS-1';
        $this->bookings->save($booking);
        $this->assertSame('DMS-1', Booking::withoutGlobalScopes()->find($booking->id)->dms_no);

        $booking->chassis_no = str_repeat('C', 19);   // too long for the column (18)
        $this->expectException(ValidationException::class);
        $this->bookings->save($booking);
    }
}
