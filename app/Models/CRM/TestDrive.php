<?php

namespace App\Models\CRM;

use App\Models\Traits\HasDataScope;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A test drive (`xlr8_crm_testdrive`), linked to its enquiry by enquiry number. Scoped through that enquiry (DEC-099).
 */
class TestDrive extends Model
{
    use CrudTrait, HasDataScope, SoftDeletes;

    protected $table = 'xlr8_crm_testdrive';

    protected $guarded = ['id'];

    // Relationship to Enquiry
    /** The test drive's enquiry (by `enquiry_no`). */
    public function enquiry()
    {
        return $this->belongsTo(Enquiry::class, 'enquiry_no', 'enquiry_no');
    }
}
