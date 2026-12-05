<?php

declare(strict_types=1);

namespace App\Services\Utils;

use App\Models\Utilities\KeyValue\KeywordMaster;
use App\Services\KeywordValueService;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;
use Illuminate\Database\Eloquent\Model;

/**
 * Keyword masters (xlr8_utils_keyword_master) — their only write path (DEC-050/055).
 * Reads stay on the cached KeywordValueService.
 *
 * @extends EntityService<KeywordMaster>
 */
final class KeywordMasterService extends EntityService
{
    protected function model(): string
    {
        return KeywordMaster::class;
    }

    /** Field definitions of a look-up keyword (DEC-050): code, keyword (unique), description, active flag. */
    public function fields(): array
    {
        return [
            Field::code('code', 50)->family('keyword_master')->label('Keyword Code')->rules('min:3')->required()->unique()->immutable(),
            Field::name('keyword')->label('Keyword')->required()->unique(),
            Field::text('description', 1000)->transform('trim_spaces'),
            Field::text('details', 5000)->transform('trim_spaces'),
            Field::json('extra_data'),
            Field::make('status')->format('1 = on, 0 = off')->rules('integer', 'in:0,1')->required()->default(1),
            Field::flag('is_recursive', false)->label('Recursive'),
            Field::flag('is_active', true),
        ];
    }

    /**
     * DEC-207 F-04: `is_active` is the one active flag (every reader filters on it); `status` (1 / 0) follows it, so the
     * two can never disagree.
     *
     * @param  array<string, mixed>  $data
     */
    protected function beforeCreate(array &$data): void
    {
        $data['status'] = ($data['is_active'] ?? true) ? 1 : 0;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function beforeUpdate(Model $model, array &$data): void
    {
        if (array_key_exists('is_active', $data)) {
            $data['status'] = $data['is_active'] ? 1 : 0;
        } elseif (array_key_exists('status', $data)) {
            $data['is_active'] = (bool) $data['status'];   // an old caller setting only status still moves the real flag
        }
    }

    /** @param  KeywordMaster  $model */
    protected function afterSave(Model $model, array $input, bool $created): void
    {
        KeywordValueService::clearCache($model->code);
    }
}
