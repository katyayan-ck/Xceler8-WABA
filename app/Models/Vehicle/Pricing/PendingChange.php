<?php

declare(strict_types=1);

namespace App\Models\Vehicle\Pricing;

use App\Models\BaseModel;

/**
 * A pricing change waiting for the Recalculate (DEC-257): a rule row (table + id) or a setting (key) changed outside a
 * run, with its values before the first pending change and now. Written only by `PendingChangeService`.
 *
 * @property int $id
 * @property string $table_name
 * @property string $row_key
 * @property string $action insert / update / delete / hard_delete / setting
 * @property string|null $label
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property int|null $created_by
 */
class PendingChange extends BaseModel
{
    protected $table = 'xlr8_vehicle_pricing_pending_changes';

    protected $fillable = [
        'table_name',
        'row_key',
        'action',
        'label',
        'before',
        'after',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'before' => 'array',
            'after' => 'array',
        ]);
    }
}
