<?php

namespace App\Models\Utilities\Docs;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * A document shared with one user (entitlement); audited.
 *
 * @property int $id
 * @property int $document_id
 * @property int|null $user_id
 * @property string|null $access_type USER, DESIGNATION, …
 * @property array<string, mixed>|null $access_combo
 */
class DocAccess extends BaseModel implements Auditable
{
    use AuditableTrait;
    use SoftDeletes;

    protected $table = 'xlr8_utils_docs_access';

    protected $fillable = [
        'document_id',
        'user_id',
        'access_type',
        'access_combo',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'access_combo' => 'array',
    ];

    /** The shared document. */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    /** The user it is shared with. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
