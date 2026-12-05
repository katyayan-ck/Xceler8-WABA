<?php

namespace App\Models\Admin;

use App\Models\Traits\HasColumnTransformations;
use App\Services\Person\PersonBankingService;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * One bank account of a person (type slot; Primary swaps). Written through PersonBankingService.
 *
 * @property mixed $account_number
 * @property mixed $account_type
 * @property mixed $bank_name
 * @property mixed $branch_name
 * @property mixed $ifsc_code
 * @property mixed $micr_code
 * @property mixed $account_holder_name
 * @property mixed $account_nature
 * @property mixed $created_by
 * @property mixed $deleted_by
 * @property mixed $is_verified
 * @property mixed $person_code
 * @property mixed $updated_by
 */
class PersonBankingDetail extends Model
{
    use CrudTrait, HasColumnTransformations, SoftDeletes;

    /** Field rules and transformations live in the entity service (DEC-050/053). */
    protected string $entityService = PersonBankingService::class;

    protected $table = 'xlr8_admin_person_banking_details';

    /*
    |--------------------------------------------------------------------------
    | DESIGN RULES
    |  - account_type replaces is_primary flag
    |  - One Primary per person_code (DB UNIQUE enforced)
    |  - First bank record for a person is auto-set to Primary
    |  - Use the service's makePrimary() to change Primary account
    |--------------------------------------------------------------------------
    */

    const ACCOUNT_TYPES = ['Primary', 'Secondary', 'Joint', 'Trust'];

    const ACCOUNT_NATURES = ['Savings', 'Current', 'Salary', 'NRO', 'NRE'];

    protected $fillable = [
        'person_code',
        'account_type',
        'bank_name',
        'branch_name',
        'account_number',
        'account_holder_name',
        'ifsc_code',
        'micr_code',
        'account_nature',
        'is_verified',
        'verified_at',
        'verified_by',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'is_verified' => 'boolean',
        'verified_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    // ── Boot ──────────────────────────────────────────────────────────────────

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (PersonBankingDetail $b) {
            if (empty($b->account_type)) {
                $exists = static::where('person_code', $b->person_code)
                    ->whereNull('deleted_at')
                    ->exists();

                $b->account_type = $exists ? 'Secondary' : 'Primary';
            }

            if (auth()->check() && empty($b->created_by)) {
                $b->created_by = auth()->id();
            }
        });

        static::updating(function (PersonBankingDetail $b) {
            if (auth()->check()) {
                $b->updated_by = auth()->id();
            }
        });

        static::deleting(function (PersonBankingDetail $b) {
            if (! $b->isForceDeleting() && auth()->check()) {
                $b->deleted_by = auth()->id();
                $b->saveQuietly();
            }
        });
    }

    // ── Relationships ──────────────────────────────────────────────────────────

    /** The account's person (by `person_code`). */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_code', 'person_code');
    }

    // ── Business logic ────────────────────────────────────────────────────────

    // ── Accessors ─────────────────────────────────────────────────────────────

    /** The account number masked except its first two and last four digits (all masked when ≤ 6 digits). */
    public function getMaskedAccountAttribute(): string
    {
        if (strlen($this->account_number) <= 6) {
            return str_repeat('*', strlen($this->account_number));
        }

        return substr($this->account_number, 0, 2)
            .str_repeat('*', strlen($this->account_number) - 6)
            .substr($this->account_number, -4);
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    /** Only primary accounts. */
    public function scopePrimary($q)
    {
        return $q->where('account_type', 'Primary');
    }

    /** Only verified accounts. */
    public function scopeVerified($q)
    {
        return $q->where('is_verified', true);
    }
}
