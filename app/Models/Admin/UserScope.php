<?php

namespace App\Models\Admin;

use App\Models\BaseModel;
use App\Models\User;
use App\Services\IAM\UserScopeService;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * One data-scope grant of a user (type + code, dated, active flag); revoked rows stay inactive. Written through UserScopeService; audited (DEC-108).
 */
class UserScope extends BaseModel implements Auditable
{
    use AuditableTrait;   // DEC-108: changes show in System → Audit log
    use CrudTrait, HasFactory;

    protected $table = 'xlr8_admin_user_scopes';

    /** Field rules and transformations live in the entity service (DEC-050/054). */
    protected string $entityService = UserScopeService::class;

    protected $fillable = [
        'user_id',
        'scope_type',
        'scope_code',
        'is_active',
        'from_date',
        'to_date',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'from_date' => 'date',
        'to_date' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];
    // Relationships

    /** The user the scope belongs to. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Scopes

    // public function scopeActive($query)
    // {
    //     return $query->where('is_active', true)
    //         ->where(function ($q) {
    //             $q->whereNull('from_date')
    //               ->orWhere('from_date', '<=', now()->toDateString());
    //         })
    //         ->where(function ($q) {
    //             $q->whereNull('to_date')
    //               ->orWhere('to_date', '>=', now()->toDateString());
    //         });
    // }

    /** Scopes of one type (branch, location…). */
    public function scopeOfType($query, string $type)
    {
        return $query->where('scope_type', $type);
    }

    /** Scopes of one user. */
    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }
}
