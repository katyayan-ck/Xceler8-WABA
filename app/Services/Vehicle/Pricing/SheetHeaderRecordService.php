<?php

declare(strict_types=1);

namespace App\Services\Vehicle\Pricing;

use App\Models\Vehicle\Pricing\SheetHeader;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;
use App\Support\Workbook\SheetAliases;
use Illuminate\Database\Eloquent\Model;

/**
 * The workbook header registry (`xlr8_vehicle_pricing_sheet_headers`) — its only write path outside migrations
 * (DEC-177 / DEC-212, Utilities → Workbook headers). The sheet and the field code are the importer's keys and never
 * change; the label, aliases, data type, required flag, order and active flag are editable. A label or alias may not
 * match another field of the same sheet (the importer could not tell the columns apart), and a required field cannot
 * be switched off. Saving clears the sheet's cached registry (`SheetHeaderService::forgetCache()`).
 *
 *   app(SheetHeaderRecordService::class)->update($header, ['aliases' => ['Ex Showroom', 'Ex-Showroom Price']]);
 *
 * @extends EntityService<SheetHeader>
 */
final class SheetHeaderRecordService extends EntityService
{
    /** Data types the importers understand. */
    public const DATA_TYPES = ['string', 'int', 'decimal', 'number', self::SKIP];

    /**
     * DEC-265: a column of an OEM report sheet that is not imported but belongs to the sheet's layout — captured from the
     * first upload so the blank export carries every column of the OEM file, in its order.
     */
    public const SKIP = 'skip';

    /** Inject `SheetHeaderService`. */
    public function __construct(private readonly SheetHeaderService $headers) {}

    protected function model(): string
    {
        return SheetHeader::class;
    }

    protected function naturalKey(): array
    {
        return ['sheet_code', 'field_code'];
    }

    /** Field definitions (DEC-050). */
    public function fields(): array
    {
        return [
            Field::text('sheet_code', 50)->label('Sheet')->required()->immutable(),
            Field::text('field_code', 100)->label('Field code')->required()->immutable(),
            Field::text('label', 191)->label('Column title')->required(),
            Field::json('aliases')->label('Other accepted titles')->each('string', 'max:191'),
            Field::choice('data_type', self::DATA_TYPES)->label('Data type'),
            Field::flag('is_required', false)->label('Required'),
            Field::integer('sort_order')->label('Order'),
            Field::flag('is_active', true)->label('Active'),
        ];
    }

    /** @param  SheetHeader  $model */
    protected function beforeUpdate(Model $model, array &$data): void
    {
        if (isset($data['aliases'])) {
            $data['aliases'] = array_values(array_unique(array_filter(array_map(fn ($a) => trim((string) $a), (array) $data['aliases']), fn ($a) => $a !== '')));
        }
        // DEC-215: a code-defined sheet's reader matches its own title — only "other accepted titles" change there
        if (isset($data['label']) && SheetAliases::isCodeSheet((string) $model->sheet_code) && trim((string) $data['label']) !== (string) $model->label) {
            $this->fail('label', 'This sheet\'s column titles are set by the import itself — add the new title under "Other accepted titles" instead.');
        }
        $required = (bool) ($data['is_required'] ?? $model->is_required);
        $active = (bool) ($data['is_active'] ?? $model->is_active);
        if ($required && ! $active) {
            $this->fail('is_active', 'A required column cannot be switched off — clear "Required" first.');
        }

        $mine = [];
        foreach ([(string) ($data['label'] ?? $model->label), ...(array) ($data['aliases'] ?? $model->aliases ?? [])] as $title) {
            $norm = $this->headers->normalizeLabel($title);
            if ($norm !== '') {
                $mine[$norm] = $title;
            }
        }
        $others = SheetHeader::query()->where('sheet_code', $model->sheet_code)->whereKeyNot($model->getKey())->where('is_active', true)->get();
        foreach ($others as $other) {
            foreach ([(string) $other->label, ...(array) ($other->aliases ?? [])] as $title) {
                $norm = $this->headers->normalizeLabel($title);
                if (isset($mine[$norm])) {
                    $this->fail(isset($data['aliases']) ? 'aliases' : 'label',
                        "\"{$mine[$norm]}\" already names the column {$other->field_code} ({$other->label}) of this sheet.");
                }
            }
        }
    }

    /** @param  SheetHeader  $model */
    protected function afterSave(Model $model, array $input, bool $created): void
    {
        $this->headers->forgetCache($model->sheet_code);
    }
}
