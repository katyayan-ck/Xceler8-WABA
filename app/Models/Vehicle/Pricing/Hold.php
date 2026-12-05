<?php

namespace App\Models\Vehicle\Pricing;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;

/**
 * A pricing hold on a scope (a price list, or ALL): while held, quotations and calculation are frozen for it.
 *
 * @property mixed $import_session_id
 * @property string $scope
 * @property bool $is_held
 * @property \Illuminate\Support\Carbon|null $held_at
 * @property int|null $held_by
 * @property string|null $hold_reason
 * @property \Illuminate\Support\Carbon|null $reopened_at
 * @property int|null $reopened_by
 * @property string|null $reopen_reason
 */
class Hold extends BaseModel
{
    protected $table = 'xlr8_vehicle_pricing_holds';

    protected $fillable = [
        'scope',
        'is_held',
        'held_at',
        'held_by',
        'hold_reason',
        'reopened_at',
        'reopened_by',
        'reopen_reason',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'is_held' => 'boolean',
            'held_at' => 'datetime',
            'reopened_at' => 'datetime',
        ]);
    }

    /** Holds currently on. */
    public function scopeHeld(Builder $query): Builder
    {
        return $query->where('is_held', true);
    }

    /** Whether the scope (default ALL) is on hold. */
    public static function isHeld(string $scope = 'ALL'): bool
    {
        $scope = strtoupper($scope);

        if (self::query()->held()->where('scope', $scope)->exists()) {
            return true;
        }

        return self::query()->held()->where('scope', 'ALL')->exists();
    }

    // Writes: App\Services\Vehicle\Pricing\PricingHoldService (holdScope / reopenScope) is the only writer (DEC-177).
}
