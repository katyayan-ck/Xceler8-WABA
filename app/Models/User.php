<?php

namespace App\Models;

use App\Models\Admin\Division;
use App\Models\Admin\Employee;
use App\Models\Admin\Person;
use App\Models\Admin\UserScope;
use App\Models\IAM\UserDeviceToken;
use App\Models\IAM\UserPermissionDenial;
use App\Models\Traits\HasColumnTransformations;
use App\Models\Utilities\Noty\NotificationsMaster;
use App\Services\IAM\UserService;
use App\Services\IdentifierService;
use App\Services\OrgService;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\Permission\Traits\HasRoles;

/**
 * A login account (Laravel auth, backpack guard, Sanctum tokens). Links to its person and employee by code; roles = designations; audited (DEC-108).
 */
class User extends Authenticatable implements Auditable
{
    use AuditableTrait;   // DEC-108: changes show in System → Audit log

    /**
     * DEC-108: never audited — secrets, the actor stamps, person_code (BUG-206) and the sign-in stamp (not a change).
     *
     * @var list<string>
     */
    protected $auditExclude = ['password', 'remember_token', 'created_by', 'updated_by', 'deleted_by', 'person_code', 'last_login_at'];

    use CrudTrait, HasApiTokens, HasColumnTransformations, HasFactory, HasRoles, Notifiable, SoftDeletes;

    /** Field rules and transformations live in the entity service (DEC-050/054). */
    protected string $entityService = UserService::class;

    protected $table = 'users';

    /**
     * Roles and permissions are minted with guard `web`. Admin requests switch the default
     * guard to `backpack` (BUG-055), so Spatie must not derive the guard from the default.
     */
    protected string $guard_name = 'web';

    protected $fillable = [
        'username',
        'password',
        'user_type',
        'person_code',
        'employee_code',
        'user_type_id',
        'avatar',
        'is_active',
        'bypass_data_scoping',
        'last_login_at',
        'remember_token',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'bypass_data_scoping' => 'boolean',
        'last_login_at' => 'datetime',
        'password_changed_at' => 'datetime',
        'must_change_password' => 'boolean',   // S5
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_code', 'code');
    }

    /**
     * The "removed" half of user-level permission overrides — a role-granted
     * permission explicitly revoked for this user only. Checked by a
     * Gate::before() hook in AppServiceProvider before any permission
     * resolves. The "added" half is Spatie's own native
     * givePermissionTo()/model_has_permissions — no extra relation needed
     * for that, $this->getDirectPermissions() already covers it.
     */
    public function permissionDenials()
    {
        return $this->hasMany(UserPermissionDenial::class);
    }

    /** @var array<string, true>|null denied permission names, loaded once per user instance (BUG-198) */
    private ?array $deniedPermissionNames = null;

    /**
     * Checked by the Gate `before` hook on every `can()` — so the denials are loaded once per user instance (one query)
     * instead of one EXISTS query per check (BUG-198).
     */
    public function deniesPermission(string $permissionName): bool
    {
        $this->deniedPermissionNames ??= $this->permissionDenials()->with('permission:id,name')->get()
            ->mapWithKeys(fn ($denial) => [(string) $denial->permission?->name => true])->all();

        return isset($this->deniedPermissionNames[$permissionName]);
    }

    /** Forget the loaded denials (after granting / revoking an override on this instance). */
    public function forgetPermissionDenials(): void
    {
        $this->deniedPermissionNames = null;
    }

    /**
     * Diff against the user's role-inherited permissions — used by the
     * "Permission Block (existing and overriding)" card on the user show
     * page. 'added' = direct grants not covered by any role; 'removed' =
     * explicit denials of an otherwise role-granted permission.
     *
     * @return array{added: array<int, string>, removed: array<int, string>}
     */
    public function permissionOverrides(): array
    {
        $roleNames = $this->getPermissionsViaRoles()->pluck('name');
        $direct = $this->getDirectPermissions()->pluck('name');
        $denied = $this->permissionDenials()->with('permission')->get()
            ->pluck('permission.name')->filter()->values();

        return [
            'added' => $direct->diff($roleNames)->values()->all(),
            'removed' => $denied->intersect($roleNames)->values()->all(),
        ];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_code', 'person_code');
    }

    /** The user's data-scope rows (all, active or not). */
    public function scopes()
    {
        return $this->hasMany(UserScope::class);
    }

    /** The user's FCM push tokens. */
    public function deviceTokens()
    {
        return $this->hasMany(UserDeviceToken::class);
    }

    /** Inbox counters (BUG-181: the v1 API and NotificationService called this, it did not exist). */
    public function getOrCreateNotificationsMaster(): NotificationsMaster
    {
        return NotificationsMaster::firstOrCreate(['user_id' => $this->id]);
    }

    /** The user's active data-scope rows. */
    public function activeScopes()
    {
        return $this->scopes()->where('is_active', true);
    }

    /** The signed-in user's org profile array (`OrgService::getCurrentUser`). */
    public function getAccessProfileAttribute(): ?array
    {
        return OrgService::getCurrentUser();
    }

    /** The employee's primary branch code, or null. */
    public function primaryBranchCode(): ?string
    {
        return $this->employee?->primary_branch_code;
    }

    /** The employee's primary location code, or null. */
    public function primaryLocationCode(): ?string
    {
        return $this->employee?->primary_loc_code;
    }

    /** The employee's primary department code, or null. */
    public function primaryDepartmentCode(): ?string
    {
        return $this->employee?->primary_dept_code;
    }

    /** The employee's primary division code, or null. */
    public function primaryDivisionCode(): ?string
    {
        return $this->employee?->primary_div_code;
    }

    /** The employee's designation code ("—" when none); the name is from the retired "post" concept. */
    public function primaryPost(): ?string
    {
        return $this->employee?->desig_code ?? $this->employee?->designation_code ?? '—';
    }

    /** The person's primary mobile (users have no mobile column). */
    public function getPrimaryMobileAttribute(): ?string
    {
        return $this->person?->primary_mobile;
    }

    /**
     * Users whose person has this primary mobile (`users` has no mobile column; contacts store the 10-digit number,
     * DEC-095 #3 / BUG-187). Used by the app OTP login.
     *
     *   User::query()->withPrimaryMobile('9876543210')->first();
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeWithPrimaryMobile($query, string $mobile)
    {
        $digits = app(IdentifierService::class)->cleanMobile($mobile) ?? $mobile;

        return $query->whereHas('person.mobileContacts', fn ($c) => $c->where('contact_type', 'Primary')->where('contact_detail', $digits));
    }

    /** The person's primary email (users have no email column). */
    public function getPrimaryEmailAttribute(): ?string
    {
        return $this->person?->primary_email;
    }

    /** All of the person's mobiles. */
    public function getAllMobilesAttribute()
    {
        return $this->person?->all_mobiles ?? collect();
    }

    /** All of the person's emails. */
    public function getAllEmailsAttribute()
    {
        return $this->person?->all_emails ?? collect();
    }

    /** All of the person's addresses. */
    public function getAllAddressesAttribute()
    {
        return $this->person?->addresses ?? collect();
    }

    /** All of the person's bank accounts. */
    public function getAllBankingAttribute()
    {
        return $this->person?->bankingDetails ?? collect();
    }

    /** Whether the user has an employee record. */
    public function isEmployee(): bool
    {
        return $this->employee()->exists();
    }

    /**
     * Dead relation: the employee–division pivot table does not exist (BUG-158); use `employee.primary_div_code` and the user's scopes.
     */
    public function divisions()
    {
        return $this->belongsToMany(Division::class, 'xlr8_admin_emp_division_pivot', 'employee_code', 'div_code');
    }

    /** Whether the user holds an active scope of that type and code (case-insensitive). */
    public function hasScope(string $type, string $code): bool
    {
        $type = strtoupper(trim($type));
        $code = strtoupper(trim($code));

        return $this->activeScopes()
            ->where('scope_type', $type)
            ->where('scope_code', $code)
            ->exists();
    }

    /** Whether the user sees every row regardless of scopes (`bypass_data_scoping`). */
    public function bypassesDataScoping(): bool
    {
        return (bool) $this->bypass_data_scoping;
    }

    /**
     * Wildcard RBAC bypass. Backed by the Spatie 'superadmin' role (matches the
     * role slug already used by UserImporter::assignRolesAndPermissions()).
     * isSuperAdmin() is distinct from bypassesDataScoping() — see known-pitfalls.md P-16.
     */
    public function isSuperAdmin(): bool
    {
        return $this->hasRole('superadmin');
    }

    /** The codes of the user's active scopes of one type. */
    public function getScopeCodes(string $type): array
    {
        $type = strtoupper(trim($type));

        return $this->activeScopes()
            ->where('scope_type', $type)
            ->pluck('scope_code')
            ->map(fn ($c) => strtoupper($c))
            ->toArray();
    }

    /** The user's active scopes grouped as [type => codes]. */
    public function getAllScopes(): array
    {
        return $this->activeScopes()
            ->get()
            ->groupBy('scope_type')
            ->map(fn ($items) => $items->pluck('scope_code')->map(fn ($c) => strtoupper($c))->toArray())
            ->toArray();
    }

    /** The person's display name, else the employee's person's, else the username. */
    public function getDisplayNameAttribute(): string
    {
        return $this->person?->display_name
            ?? $this->employee?->person?->display_name
            ?? $this->username
            ?? 'N/A';
    }

    /** Up to two initials of the display name, for the avatar. */
    public function getAvatarInitialsAttribute(): string
    {
        $name = $this->display_name;
        $words = explode(' ', trim($name));
        $initials = '';
        foreach ($words as $word) {
            $initials .= strtoupper(substr($word, 0, 1));
        }

        return substr($initials, 0, 2) ?: 'U';
    }

    /**
     * Avatar for the top bar and My Account (config backpack.base.avatar_type, DEC-072): the person's profile photo,
     * or null so the initials show. Replaces Gravatar (users have no email; it made an external call).
     */
    public function profilePhotoUrl(): ?string
    {
        $url = $this->person?->getFirstMediaUrl('profile_photos');

        return $url !== null && $url !== '' ? $url : null;
    }

    /** The employee's designation name (or code), or null. */
    public function getPrimaryDesignationAttribute(): ?string
    {
        return $this->employee?->designation?->name
            ?? $this->employee?->desig_code
            ?? null;
    }

    /** The user's active scopes as [type => unique codes] (same shape as getAllScopes()). */
    public function getAllAccessScopesAttribute(): array
    {
        return $this->activeScopes()
            ->get()
            ->groupBy('scope_type')
            ->map(fn ($items) => $items->pluck('scope_code')->unique()->values()->toArray())
            ->toArray();
    }

    protected static function boot()
    {
        parent::boot();
    }
}
