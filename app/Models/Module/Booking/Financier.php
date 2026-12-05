<?php

namespace App\Models\Module\Booking;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Columns (live schema, declared for static analysis — DEC-131):
 *
 * @property mixed $id
 * @property mixed $name
 * @property mixed $short_name
 * @property mixed $status
 * @property mixed $created_at
 * @property mixed $created_by
 * @property mixed $updated_at
 * @property mixed $updated_by
 * @property mixed $deleted_at
 * @property mixed $deleted_by
 */
class Financier extends BaseModel
{
    use SoftDeletes;

    protected $table = 'xlr8_booking_financier';

    /**
     * The attributes to be fillable from the model.
     *
     * A dirty hack to allow fields to be fillable by calling empty fillable array
     *
     * @var list<string>
     */
    protected $fillable = [];

    protected $guarded = ['id'];
}
