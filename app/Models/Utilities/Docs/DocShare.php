<?php

namespace App\Models\Utilities\Docs;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * A share of a document, a folder (and everything below it) or a pack (DEC-225, My Docs phase 2): to a user, a
 * designation, a department or an org scope, at a level, optionally until a date. Written only by
 * `App\Services\Platform\Docs\DocShareService`; audited.
 *
 * @property int $id
 * @property string $target_type DOCUMENT, FOLDER or GROUP
 * @property int $target_id
 * @property string $grantee_type USER, DESIGNATION, DEPARTMENT or SCOPE
 * @property int|null $user_id
 * @property string|null $grantee_code
 * @property string|null $scope_type
 * @property string $level VIEW, DOWNLOAD, EDIT or MANAGE
 * @property Carbon|null $until
 * @property string|null $message
 * @property int|null $shared_by
 */
class DocShare extends BaseModel implements Auditable
{
    use AuditableTrait;
    use SoftDeletes;

    /** Levels in rising order (DEC-224 #1: VIEW previews only; DOWNLOAD and above download). */
    public const LEVELS = ['VIEW' => 1, 'DOWNLOAD' => 2, 'EDIT' => 3, 'MANAGE' => 4];

    public const TARGETS = ['DOCUMENT', 'FOLDER', 'GROUP'];

    public const GRANTEES = ['USER', 'DESIGNATION', 'DEPARTMENT', 'SCOPE'];

    protected $table = 'xlr8_utils_docs_share';

    protected $fillable = [
        'target_type',
        'target_id',
        'grantee_type',
        'user_id',
        'grantee_code',
        'scope_type',
        'level',
        'until',
        'message',
        'shared_by',
    ];

    protected $casts = [
        'target_id' => 'integer',
        'user_id' => 'integer',
        'shared_by' => 'integer',
        'until' => 'date',
    ];

    /** The user it is shared with (USER shares). */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Who made the share. */
    public function sharer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shared_by');
    }

    /**
     * Shares still in force (no end date, or ending today or later).
     *
     * @param  Builder<DocShare>  $query
     * @return Builder<DocShare>
     */
    public function scopeLive(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('until')->orWhere('until', '>=', now()->toDateString()));
    }

    /** Whether level `$have` reaches level `$need`. */
    public static function reaches(?string $have, string $need): bool
    {
        return $have !== null && (self::LEVELS[$have] ?? 0) >= (self::LEVELS[$need] ?? 99);
    }

    /** The higher of two levels (null = none). */
    public static function max(?string $a, ?string $b): ?string
    {
        if ($a === null) {
            return $b;
        }
        if ($b === null) {
            return $a;
        }

        return (self::LEVELS[$a] ?? 0) >= (self::LEVELS[$b] ?? 0) ? $a : $b;
    }
}
