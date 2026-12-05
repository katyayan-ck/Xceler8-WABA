<?php

declare(strict_types=1);

namespace App\Services\Sales\Lead;

use App\Models\CRM\Lead;
use App\Rules\VehicleVariant;
use App\Services\DateFormatService;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Leads (`xlr8_crm_leads`) — their only write path (DEC-050 / DEC-177, to-do 1.61). The fields are the former
 * `LeadRequest` rules and the model's column transforms in one place. A new lead gets its number (`LD` + the next id,
 * six digits) and today's capture date; the status is required once the lead exists. The expected delivery date is read
 * as ISO `Y-m-d` or the site's display format (the create and edit forms send one each).
 *
 *   app(LeadService::class)->create(['source_code' => 'WALKIN', 'first_name' => 'asha', 'mobile' => '9800000001',
 *       'segment_code' => 'PV', 'model_code' => 'THAR', 'variant_code' => 'THAR-LX', 'color_code' => 'RD', 'priority' => 'high']);
 *
 * @extends EntityService<Lead>
 */
final class LeadService extends EntityService
{
    protected function model(): string
    {
        return Lead::class;
    }

    protected function naturalKey(): array
    {
        return ['lead_no'];
    }

    /** Field definitions of a lead (DEC-050). */
    public function fields(): array
    {
        return [
            Field::text('lead_no', 50)->label(__('sales.fields.lead_no'))->immutable(),
            Field::date('capture_date')->label(__('sales.fields.capture_date'))->immutable(),
            Field::reference('source_code', 'xlr8_crm_lead_sources', 50)->label(__('sales.fields.source_code'))->required(),
            Field::text('referral_details', 255)->label(__('sales.fields.referral_details')),
            Field::name('first_name', 100)->label(__('sales.fields.first_name'))->required(),
            Field::name('last_name', 100)->label(__('sales.fields.last_name')),
            Field::phone('mobile')->label(__('sales.fields.mobile'))->required(),
            Field::email('email')->label(__('sales.fields.email'))->rules('max:150'),
            Field::text('occupation', 150)->label(__('sales.fields.occupation')),
            Field::reference('segment_code', 'xlr8_vehicle_segment', 50)->synonyms('Segment')->label(__('sales.fields.segment_code'))->required(),
            Field::reference('model_code', 'xlr8_vehicle_model', 50)->synonyms('Model')->label(__('sales.fields.model_code'))->required(),
            Field::make('variant_code')->label(__('sales.fields.variant_code'))->format('Variant code or full vehicle code')
                ->transform('trim', 'uppercase')->rules('string', 'max:50', new VehicleVariant)->required(),   // DEC-165
            Field::reference('color_code', 'xlr8_vehicle_color', 50)->label(__('sales.fields.color_code'))->required(),
            Field::make('expected_delivery_date')->label(__('sales.fields.expected_delivery_date'))->format('Date (stored YYYY-MM-DD)')
                ->transform(fn (string $value): string => $this->isoDate($value))->rules('date'),
            Field::text('priority', 20)->label(__('sales.fields.priority'))->required(),
            Field::text('status', 30)->label(__('sales.fields.status')),
            Field::make('notes')->label(__('sales.fields.notes'))->transform('trim')->rules('string'),
        ];
    }

    /** @param  array<string, mixed>  $data */
    protected function beforeCreate(array &$data): void
    {
        // numbering looks past the user's data scope (DEC-071): a scoped user must not reuse a number
        $last = Lead::withoutDataScope()->withTrashed()->latest('id')->value('id');
        $data['lead_no'] = 'LD'.str_pad((string) ((int) $last + 1), 6, '0', STR_PAD_LEFT);
        $data['capture_date'] = now()->toDateString();
    }

    /**
     * @param  Lead  $model
     * @param  array<string, mixed>  $data
     */
    protected function beforeUpdate(Model $model, array &$data): void
    {
        if (array_key_exists('status', $data) && trim((string) $data['status']) === '') {
            $this->fail('status', __('validation.required', ['attribute' => __('sales.fields.status')]));
        }
    }

    /** ISO `Y-m-d`, the site's display format, or anything Carbon reads → `Y-m-d`; unreadable text is left for the rule. */
    private function isoDate(string $value): string
    {
        foreach (['Y-m-d', app(DateFormatService::class)->phpFormat()] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $value);
                if ($date !== null && $date->format($format) === $value) {
                    return $date->format('Y-m-d');
                }
            } catch (Throwable) {
                // try the next format
            }
        }
        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (Throwable) {
            return $value;
        }
    }
}
