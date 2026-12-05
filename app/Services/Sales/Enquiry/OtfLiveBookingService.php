<?php

declare(strict_types=1);

namespace App\Services\Sales\Enquiry;

use App\Models\CRM\OtfLiveBooking;
use App\Support\Entity\EntityService;

/**
 * The DMS live bookings (`xlr8_crm_live_booking`, the CRM Data workbook's Live Booking sheet — DEC-296) — their only
 * write path. Same fields as the total bookings (`OtfBookingService::fields()`, one definition); the import empties the
 * table (`clear()`) and adds the sheet's rows through `importLeniently()` (format, never reject — DEC-180).
 *
 *   $service = app(OtfLiveBookingService::class);
 *   $service->clear();
 *   [$row, $warnings] = $service->importLeniently(['booking_number' => 'BK-1', 'booking_date' => '2026-10-01', …]);
 *
 * @extends EntityService<OtfLiveBooking>
 */
final class OtfLiveBookingService extends EntityService
{
    protected function model(): string
    {
        return OtfLiveBooking::class;
    }

    protected function naturalKey(): array
    {
        return ['booking_number'];
    }

    /** The fields of a total booking row (`OtfBookingService`), so both tables keep one definition. */
    public function fields(): array
    {
        return app(OtfBookingService::class)->fields();
    }

    /**
     * Remove every live booking for good (soft-deleted ones too) — each upload of the Live Booking sheet replaces the
     * list (owner 20-11: "the data will always be stashed and then added").
     *
     * @return int rows removed
     */
    public function clear(): int
    {
        $removed = 0;
        OtfLiveBooking::query()->withoutGlobalScopes()->withTrashed()->orderBy('id')->chunkById(500, function ($rows) use (&$removed): void {
            foreach ($rows as $row) {
                $this->forceDelete($row);
                $removed++;
            }
        });

        return $removed;
    }
}
