<?php

namespace App\Models\Module\Spare;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Model of the table `xlr8_spare_closure` (XlSpareClosure). */
class XlSpareClosure extends BaseModel
{
    use SoftDeletes;

    protected $table = 'xlr8_spare_closure';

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
