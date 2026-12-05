<?php

declare(strict_types=1);

namespace App\Models\Module\Oem;

use App\Models\BaseModel;
use App\Services\Sales\OemReports\OemSheets;

/**
 * A row of one of the OEM report tables (DEC-265). The fillable columns are the table's imported columns from the
 * sheet catalogue (`OemSheets::columnsOf()`) plus the bookkeeping columns, so the catalogue stays the one list.
 * Rows are written only by the table's entity service (`OemSheets::SERVICES`).
 */
abstract class OemRecord extends BaseModel
{
    /** The catalogue's table key (`OemSheets::SERVICES`). */
    public const TABLE_KEY = '';

    /** Columns every OEM table has besides its imported ones. */
    public const BOOKKEEPING = ['source', 'branch_code', 'dealer_channel', 'location_code', 'financier_id', 'import_log_id', 'source_row'];

    /** @param  array<string, mixed>  $attributes */
    public function __construct(array $attributes = [])
    {
        $this->fillable = array_merge(array_keys(OemSheets::columnsOf(static::TABLE_KEY)), self::BOOKKEEPING);
        parent::__construct($attributes);
    }

    /**
     * Money and rates as decimals, so a re-imported "887254" equals the stored "887254.00" (an unchanged row is not
     * rewritten).
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        $casts = [];
        foreach (OemSheets::columnsOf(static::TABLE_KEY) as $column => $type) {
            if ($type === 'amount') {
                $casts[$column] = 'decimal:2';
            } elseif ($type === 'rate' || $type === 'qty') {
                $casts[$column] = 'decimal:3';
            }
        }

        return array_merge(parent::casts(), $casts);
    }
}
