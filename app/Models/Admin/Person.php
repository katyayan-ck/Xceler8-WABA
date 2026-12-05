<?php

namespace App\Models\Admin;

use App\Models\Traits\HasColumnTransformations;
use App\Models\User;
use App\Services\Person\PersonRecordService;
use App\Support\Privacy\BlindIndex;
use App\Support\Privacy\EncryptedIdentifier;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * A person (natural key `person_code`): employees, customers, DSAs and referrers alike; contacts, addresses and bank accounts hang off the code. Written through PersonRecordService (DEC-053). Not audited (PII).
 *
 * @property mixed $created_by
 * @property mixed $deleted_by
 * @property mixed $display_name
 * @property mixed $dob
 * @property mixed $entity_type
 * @property mixed $first_name
 * @property mixed $last_name
 * @property mixed $middle_name
 * @property mixed $person_code
 * @property mixed $salutation
 * @property mixed $updated_by
 */
class Person extends Model implements HasMedia
{
    use CrudTrait, HasColumnTransformations, InteractsWithMedia, SoftDeletes;

    /** Field rules and transformations live in the entity service (DEC-050/053). */
    protected string $entityService = PersonRecordService::class;

    protected $table = 'xlr8_admin_person';

    /*
    |--------------------------------------------------------------------------
    | DESIGN RULES
    |  - person_code is IMMUTABLE. Derived at creation, never changed.
    |  - Individual: Aadhaar (priority) → PAN → fallback PERS-XXXXXX
    |    If PAN used at creation and Aadhaar added later → code stays as PAN.
    |  - Legal entity: PAN → TAN → GST → fallback
    |  - All child tables link via person_code, NOT person_id integer FK
    |  - NO mobile_/email_ columns — these live in xlr8_admin_person_contacts
    |--------------------------------------------------------------------------
    */

    protected $fillable = [
        'person_code',
        'entity_type',
        'salutation',
        'first_name',
        'middle_name',
        'last_name',
        'display_name',
        'gender',
        'dob',
        'marital_status',
        'spouse_name',
        'occupation',
        'aadhaar_no',
        'pan_no',
        'gst_no',
        'tan_no',
        'extra_data',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        // DEC-216 / D-10: encrypted at rest; the blind index serves uniqueness and exact look-ups
        'aadhaar_no' => EncryptedIdentifier::class.':aadhaar,aadhaar_hash',
        'pan_no' => EncryptedIdentifier::class.':pan,pan_hash',
        'dob' => 'date',
        'extra_data' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    // ── Boot ──────────────────────────────────────────────────────────────────

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (Person $p) {
            if (empty($p->person_code)) {
                // BUG-206 / DEC-207 F-12: a generated code, never a government ID (this backstop used to take Aadhaar / PAN)
                $p->person_code = static::generateFallbackCode();
            }
            if (auth()->check() && empty($p->created_by)) {
                $p->created_by = auth()->id();
            }
        });

        static::updating(function (Person $p) {
            // IMMUTABLE — silently revert any change attempt
            if ($p->isDirty('person_code')) {
                $p->person_code = $p->getOriginal('person_code');
            }
            if (auth()->check()) {
                $p->updated_by = auth()->id();
            }
        });

        static::deleting(function (Person $p) {
            if (! $p->isForceDeleting() && auth()->check()) {
                $p->deleted_by = auth()->id();
                $p->saveQuietly();
            }
        });
    }

    // ── Code derivation ───────────────────────────────────────────────────────

    /**
     * A generated person code from the next id: `PERS-` + six digits. Called from the `creating` hook, inside the save
     * transaction: the locking read makes a second, simultaneous create wait instead of taking the same code (D-01).
     */
    public static function generateFallbackCode(): string
    {
        $last = static::withTrashed()->lockForUpdate()->max('id') ?? 0;

        return 'PERS-'.str_pad((string) ($last + 1), 6, '0', STR_PAD_LEFT);
    }

    // ── Relationships ──────────────────────────────────────────────────────────

    /**
     * The person's contacts (mobiles, emails…).
     *
     * @return HasMany<PersonContact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(PersonContact::class, 'person_code', 'person_code');
    }

    /**
     * The person's mobile contacts.
     *
     * @return HasMany<PersonContact, $this>
     */
    public function mobileContacts(): HasMany
    {
        return $this->contacts()->where('data_type', 'Mobile');
    }

    /**
     * The person's email contacts.
     *
     * @return HasMany<PersonContact, $this>
     */
    public function emailContacts(): HasMany
    {
        return $this->contacts()->where('data_type', 'Email');
    }

    /**
     * The person's addresses.
     *
     * @return HasMany<PersonAddress, $this>
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(PersonAddress::class, 'person_code', 'person_code');
    }

    /**
     * The person's bank accounts.
     *
     * @return HasMany<PersonBankingDetail, $this>
     */
    public function bankingDetails(): HasMany
    {
        return $this->hasMany(PersonBankingDetail::class, 'person_code', 'person_code');
    }

    /**
     * The person's employee record, if any.
     *
     * @return HasOne<Employee, $this>
     */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class, 'person_code', 'person_code');
    }

    /**
     * The person's login user, if any.
     *
     * @return HasOne<User, $this>
     */
    public function user(): HasOne
    {
        return $this->hasOne(User::class, 'person_code', 'person_code');
    }

    /** Departments this person heads (legacy `head_id`). */
    public function headedDepartments(): HasMany
    {
        return $this->hasMany(Department::class, 'head_id');
    }

    /** Divisions this person heads (legacy `head_id`). */
    public function headedDivisions(): HasMany
    {
        return $this->hasMany(Division::class, 'head_id');
    }

    // ── Accessors ─────────────────────────────────────────────────────────────

    /** First, middle and last name joined. */
    public function getFullNameAttribute(): string
    {
        return trim(collect([$this->first_name, $this->middle_name, $this->last_name])
            ->filter()
            ->implode(' '));
    }

    /** The primary mobile number, or null. */
    public function getPrimaryMobileAttribute(): ?string
    {
        return $this->mobileContacts()
            ->where('contact_type', 'Primary')
            ->whereNull('deleted_at')
            ->value('contact_detail');
    }

    /** The primary email address, or null. */
    public function getPrimaryEmailAttribute(): ?string
    {
        return $this->emailContacts()
            ->where('contact_type', 'Primary')
            ->whereNull('deleted_at')
            ->value('contact_detail');
    }

    /** The primary address row, or null. */
    public function getPrimaryAddressAttribute(): ?PersonAddress
    {
        return $this->addresses()
            ->where('address_type', 'Primary')
            ->whereNull('deleted_at')
            ->first();
    }

    /** The primary bank account row, or null. */
    public function getPrimaryBankAttribute(): ?PersonBankingDetail
    {
        return $this->bankingDetails()
            ->where('account_type', 'Primary')
            ->whereNull('deleted_at')
            ->first();
    }

    // Add at the end of accessors section
    /** Every email address of the person. */
    public function getAllEmailsAttribute(): Collection
    {
        return $this->emailContacts()->pluck('contact_detail');
    }

    /** Every mobile number of the person. */
    public function getAllMobilesAttribute(): Collection
    {
        return $this->mobileContacts()->pluck('contact_detail');
    }

    /** Every address row of the person. */
    public function getAllAddressesAttribute(): Collection
    {
        return $this->addresses;
    }

    /** Every bank account row of the person. */
    public function getAllBankingAttribute(): Collection
    {
        return $this->bankingDetails;
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    /** People whose name, code or contacts match the term. */
    public function scopeSearch($q, string $term)
    {
        return $q->where(
            fn ($s) => $s
                ->where('first_name', 'like', "%{$term}%")
                ->orWhere('last_name', 'like', "%{$term}%")
                ->orWhere('display_name', 'like', "%{$term}%")
                ->orWhere('person_code', 'like', "%{$term}%")
                // DEC-216 / D-10: encrypted — only a full PAN / Aadhaar matches, by its blind index
                ->orWhere('pan_hash', BlindIndex::of('pan', (string) $term))
                ->orWhere('aadhaar_hash', BlindIndex::of('aadhaar', (string) $term))
        );
    }

    /** Only individuals. */
    public function scopeIndividuals($q)
    {
        return $q->where('entity_type', 'individual');
    }

    /** Only legal entities (companies, firms). */
    public function scopeLegalEntities($q)
    {
        return $q->where('entity_type', 'legal_entity');
    }

    // ── Media ─────────────────────────────────────────────────────────────────

    /** The person's `identity_documents` and `profile_photos` collections. */
    public function registerMediaCollections(): void
    {
        // parent::registerMediaCollections();

        $this->addMediaCollection('identity_documents')
            ->acceptsMimeTypes(['application/pdf', 'image/jpeg', 'image/png'])
            ->useDisk('public');

        $this->addMediaCollection('profile_photos')
            ->acceptsMimeTypes(['image/jpeg', 'image/png'])
            ->useDisk('public');
    }
}
