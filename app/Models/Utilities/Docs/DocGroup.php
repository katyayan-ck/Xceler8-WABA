<?php

namespace App\Models\Utilities\Docs;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * A user's document group / pack (also the download cart); audited.
 *
 * @property mixed $description
 * @property mixed $name
 * @property mixed $user_id
 */
class DocGroup extends BaseModel implements Auditable
{
    use AuditableTrait;
    use SoftDeletes;

    protected $table = 'xlr8_utils_docs_group';

    protected $fillable = [
        'user_id',
        'name',
        'description',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    /** The group's owner. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The documents in the group.
     *
     * @return BelongsToMany<Document, $this>
     */
    public function documents(): BelongsToMany
    {
        return $this->belongsToMany(Document::class, 'xlr8_utils_docs_group_pivot', 'doc_group_id', 'document_id')->withTimestamps();
    }
}
