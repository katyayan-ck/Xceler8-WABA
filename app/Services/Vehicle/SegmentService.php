<?php

declare(strict_types=1);

namespace App\Services\Vehicle;

use App\Models\Vehicle\Segment;
use App\Models\Vehicle\SubSegment;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;
use Illuminate\Database\Eloquent\Model;

/**
 * Vehicle segment — the only write path (DEC-050).
 *
 * @extends EntityService<Segment>
 */
final class SegmentService extends EntityService
{
    protected function model(): string
    {
        return Segment::class;
    }

    /**
     * WhatsApp team code => segment column holding that team's WhatsApp phone number id (DEC-270).
     *
     * @var array<string, string>
     */
    public const WABA_COLUMNS = [
        'SLS' => 'sales_waba_id',
        'SRV' => 'service_waba_id',
        'INS' => 'insurance_waba_id',
    ];

    /** Field definitions of a vehicle segment (DEC-050): code (max 5), name, the three WhatsApp ids (DEC-270), active flag. */
    public function fields(): array
    {
        return [
            // max 5: variants store segment_code in varchar(5).
            Field::code('code', 5)->family('segment')->label(__('vehicle.fields.code'))->required()->unique()->immutable(),
            Field::name('name')->label(__('vehicle.fields.name'))->required(),
            self::wabaField('sales_waba_id'),
            self::wabaField('service_waba_id'),
            self::wabaField('insurance_waba_id'),
            Field::flag('is_active')->label(__('vehicle.fields.is_active')),
        ];
    }

    /**
     * The WhatsApp phone number id a segment's team sends from (DEC-270), or null when the segment is unknown or the
     * id is not set. Inactive segments still answer: old enquiries keep their segment.
     *
     * @param  string  $team  SLS (Sales), SRV (Service) or INS (Insurance), any case
     *
     * @throws \InvalidArgumentException for any other team code
     */
    public function wabaId(?string $segmentCode, string $team): ?string
    {
        $column = self::WABA_COLUMNS[strtoupper(trim($team))]
            ?? throw new \InvalidArgumentException("Unknown WhatsApp team '{$team}': use SLS, SRV or INS.");
        $code = strtoupper(trim((string) $segmentCode));
        if ($code === '') {
            return null;
        }
        $id = Segment::where('code', $code)->value($column);

        return $id === null || $id === '' ? null : (string) $id;
    }

    /** One WhatsApp phone number id column (DEC-270): letters and digits only, max 15, blank = not set. */
    private static function wabaField(string $name): Field
    {
        return Field::make($name)
            ->format('Letters and digits, max 15')
            ->transform('trim')
            ->rules('string', 'max:15', 'regex:/^[A-Za-z0-9]+$/')
            ->label(__('vehicle.fields.'.$name));
    }

    /** DEC-089: every segment has a sub-segment with the same code and name (skipped if that code is already taken). */
    protected function afterSave(Model $model, array $input, bool $created): void
    {
        if ($created && ! SubSegment::withTrashed()->where('code', $model->code)->exists()) {
            app(SubSegmentService::class)->create([
                'segment_code' => $model->code,
                'code' => $model->code,
                'name' => $model->name,
                'is_active' => true,
            ]);
        }
    }

    protected function beforeUpdate(Model $model, array &$data): void
    {
        if ($model->is_active && array_key_exists('is_active', $data) && ! $data['is_active']) {
            $active = SubSegment::where('segment_code', $model->code)->where('is_active', 1)->count();
            if ($active > 0) {
                $this->fail('is_active', "Cannot deactivate the segment: {$active} active sub segment(s) use it.");
            }
        }
    }
}
