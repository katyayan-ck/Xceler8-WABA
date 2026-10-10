<?php

namespace App\Models\Admin;

use App\Models\BaseModel;
use App\Models\Traits\HasColumnTransformations;
use App\Services\Org\BranchService;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/** A branch (org master, code key). Written through BranchService (DEC-050); audited (DEC-108). */
class Branch extends BaseModel implements Auditable
{
    use AuditableTrait;   // DEC-108: changes show in System → Audit log
    use CrudTrait, HasColumnTransformations, SoftDeletes;

    protected $table = 'xlr8_admin_branch';

    // Schema has code (varchar 255 unique) AND branch_code (varchar 10 short org key).
    // All cross-table FKs in employee/location/post use branch_code.
    protected $fillable = [
        'code',
        'name',
        'description',
        'phone',
        'email',
        'address',
        'city',
        'state',
        'pincode',
        'latitude',
        'longitude',
        'is_head_office',
        'is_active',
    ];

    /** Field formats, transforms and rules live in the entity service (DEC-050). */
    protected string $entityService = BranchService::class;

    /** The inherited `documents` collection plus the branch's single `branch_image`. */
    public function registerMediaCollections(): void
    {
        parent::registerMediaCollections();

        $this->addMediaCollection('branch_image')
            ->singleFile()
            ->acceptsMimeTypes([
                'image/jpeg',
                'image/png',
                'image/webp',
            ])
            ->useDisk('public');
    }

    // protected $casts = [
    //     'is_head_office' => 'boolean',
    //     'is_active'      => 'boolean',
    //     'latitude'       => 'float',
    //     'longitude'      => 'float',
    // ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'is_head_office' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            // is_active already in BaseModel, no need to repeat
        ]);
    }

    /** Routes bind branches by `code`. */
    public function getRouteKeyName(): string
    {
        return 'code';
    }

    // ── Relations ─────────────────────────────────────────────────────────────
    /** The branch's locations (by `branch_code`). */
    public function locations(): HasMany
    {
        // location.branch_code → branch.branch_code
        return $this->hasMany(Location::class, 'branch_code', 'code');
    }

    /** Employees whose primary branch this is (keyed on code, BUG-082). */
    public function primaryEmployees(): HasMany
    {
        // Keyed on code: branch_code is never populated (BUG-082, DEC-044).
        return $this->hasMany(Employee::class, 'primary_branch_code', 'code');
    }

    // ── Scopes ────────────────────────────────────────────────────────────────
    // public function scopeActive($q)
    // {
    //     return $q->where('is_active', true);
    // }
    /** Only the head-office branch(es). */
    public function scopeHeadOffice($q)
    {
        return $q->where('is_head_office', true);
    }

    /** Branches in a city. */
    public function scopeByCity($q, $city)
    {
        return $q->where('city', $city);
    }
    // public function scopeByState($q, $s)
    // {
    //     return $q->where('state', $s);
    // }

    // ── Mutators ──────────────────────────────────────────────────────────────
    // public function setBranchCodeAttribute(string $v): void
    // {
    //     $this->attributes['branch_code'] = strtoupper(trim($v));
    // }

    // ── Accessors ─────────────────────────────────────────────────────────────
    /** Address, city, state and pincode joined with commas (blank parts left out). */
    public function getFullAddressAttribute(): string
    {
        return implode(', ', array_filter([
            $this->address,
            $this->city,
            $this->pincode,
        ]));
    }
}
