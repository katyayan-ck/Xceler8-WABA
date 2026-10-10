<?php

namespace App\Models\Admin;

use App\Models\BaseModel;
use App\Models\User;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A user type a person holds (employee, customer, DSA…), one of them primary. */
class PersonUserType extends BaseModel
{
    use CrudTrait, SoftDeletes;

    protected $table = 'xlr8_admin_person_user_types';

    public const USER_TYPES = [
        'Emp',
        'Cust',
        'DSA',
        'Insurer',
        'Associate',
        'Promoter',
        'Referrer',
    ];

    protected $fillable = [
        'person_code',
        'user_id',
        'user_type',
        'is_primary',
        'is_active',
        'meta',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
        'is_active' => 'boolean',
        'meta' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    // Relationships
    /** The row's person (by `person_code`). */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_code', 'person_code');
    }

    /** The login user linked to this user type, if any. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    // Scopes
    /** Only primary user types. */
    public function scopePrimary(Builder $query): Builder
    {
        return $query->where('is_primary', true);
    }

    /** Only active user types. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Rows of one user type. */
    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('user_type', $type);
    }

    /** Rows of one person. */
    public function scopeForPerson(Builder $query, string $personCode): Builder
    {
        return $query->where('person_code', $personCode);
    }

    /** Make this the person's primary user type (the others lose the flag). */
    public function makePrimary(): void
    {
        static::where('person_code', $this->person_code)
            ->where('is_primary', true)
            ->where('id', '!=', $this->id)
            ->whereNull('deleted_at')
            ->update(['is_primary' => false]);

        $this->is_primary = true;
        $this->save();
    }
}
