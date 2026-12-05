<?php

declare(strict_types=1);

namespace App\Services\Sales\Booking\Records;

use App\Models\Module\Insurance\BookingInsurance;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;

/**
 * Booking insurance rows (`xlr8_booking_insurance`) — their only write path (DEC-177, to-do 1.61, BT-093). The booking workflow services
 * (`App\Services\Sales\Booking\Booking*Service`) keep the business rules and call this service to save: `save($model)`
 * after setting attributes, or `create()` / `update()` / `upsert()`.
 *
 * The fields are the live columns with the checks MySQL strict mode already applied (length, number, date), values
 * trimmed, and a blank kept as '' (the legacy code and lists compare with ''); NOT NULL columns without a default get
 * '' / 0 so a save that worked before still works. No new required field — the workflow services validate their forms.
 *
 * @extends EntityService<BookingInsurance>
 */
final class InsuranceRecordService extends EntityService
{
    protected function model(): string
    {
        return BookingInsurance::class;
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
            Field::make('source')->rules('numeric'),
            Field::make('insurer')->rules('numeric'),
            $text('insurer_code', 20),
            $text('pol_no', 50),
            Field::make('pol_date')->rules('date'),
            Field::make('pol_type')->rules('numeric'),
            Field::make('pol_tenure')->rules('numeric'),
            $text('policy_type', 50),
            $text('insured_name', 50),
            $text('mob_no', 50),
            $text('rgn_no', 50),
            Field::make('yom')->rules('numeric'),
            Field::make('ncb')->rules('numeric'),
            $text('vh_class', 50),
            Field::make('pol_effective_date')->rules('date'),
            Field::make('pol_expiry_date')->rules('date'),
            $text('product_type', 50),
            $text('model', 50),
            $text('vh_body_type', 50),
            $text('fuel', 50),
            $text('vin', 50),
            $text('engine_no', 50),
            Field::make('created_date')->rules('date'),
            $text('payment_generation', 50),
            $text('payment_no', 50),
            Field::make('od_discount')->rules('numeric'),
            Field::make('total_idv')->rules('numeric'),
            Field::make('addon_prem_a')->rules('numeric'),
            Field::make('netod_prem_a')->rules('numeric'),
            Field::make('net_prem')->rules('numeric'),
            Field::make('imt23')->rules('numeric'),
            Field::make('gross_prem')->rules('numeric'),
            Field::make('prev_pol_no')->rules('numeric'),
            $text('prev_insurance_company', 50),
            Field::make('own_dmg_cover_start')->rules('date'),
            Field::make('own_dmg_cover_end')->rules('date'),
            Field::make('liability_cover_start')->rules('date'),
            Field::make('liability_cover_end')->rules('date'),
            Field::make('cpa_cover_start')->rules('date'),
            Field::make('cpa_cover_end')->rules('date'),
            $text('64vb_status', 50),
            $text('bundle_addon', 50),
            Field::make('status')->rules('numeric'),
            Field::make('created_by')->rules('numeric'),
            Field::make('updated_by')->rules('numeric'),
            Field::make('deleted_by')->rules('numeric'),
        ];
    }
}
