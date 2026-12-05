<?php

namespace App\Models\Core;

use Illuminate\Database\Eloquent\Model;

/**
 * The schedule of one imported worksheet: cut-off date and consumption frequency / date / time.
 * Keyed by `source` + `sheet_key` (see SalesImportController::SHEETS).
 */
class ImportSheetSetting extends Model
{
    protected $table = 'import_sheet_settings';

    public const FREQUENCIES = [
        'daily' => 'Daily',
        'weekly' => 'Weekly',
        'fortnightly' => 'Fortnightly',
        'monthly' => 'Monthly',
        'on_demand' => 'On demand',
    ];

    protected $fillable = [
        'source', 'sheet_key', 'cut_off_date', 'consumption_frequency', 'consumption_date', 'consumption_time', 'updated_by',
    ];

    protected $casts = [
        'cut_off_date' => 'date',
        'consumption_date' => 'date',
    ];

    /** The consumption frequency as its label, or null when none is set. */
    public function frequencyLabel(): ?string
    {
        return $this->consumption_frequency ? (self::FREQUENCIES[$this->consumption_frequency] ?? $this->consumption_frequency) : null;
    }

    /** `HH:MM` for display and for the time input. */
    public function timeHm(): ?string
    {
        return $this->consumption_time ? substr((string) $this->consumption_time, 0, 5) : null;
    }
}
