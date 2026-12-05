<?php

namespace App\Models\Utilities\Docs;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * A folder of My Docs (DEC-223 / DEC-224): COMPANY folders are shaped by `utl.docs.fldr` holders and seen by every
 * `utl.docs.vw` holder (their files still pass `Docs::canView()`); PERSONAL folders belong to their owner and the people
 * they are shared with (DEC-225; visibility in `DocFolderService`).
 * `path` holds the ids from the root down to this folder (`/1/7/23/`), so a branch is one `LIKE` away.
 * Written only by `App\Services\Platform\Docs\DocFolderService`; audited.
 *
 * @property int $id
 * @property int|null $parent_id
 * @property string $name
 * @property string $path
 * @property int $depth
 * @property int $sort_order
 * @property string|null $colour
 * @property string $kind COMPANY or PERSONAL
 * @property int|null $owner_id
 */
class DocFolder extends BaseModel implements Auditable
{
    use AuditableTrait;
    use SoftDeletes;

    public const COMPANY = 'COMPANY';

    public const PERSONAL = 'PERSONAL';

    protected $table = 'xlr8_utils_docs_folder';

    protected $fillable = [
        'parent_id',
        'name',
        'path',
        'depth',
        'sort_order',
        'colour',
        'kind',
        'owner_id',
    ];

    protected $casts = [
        'parent_id' => 'integer',
        'depth' => 'integer',
        'sort_order' => 'integer',
        'owner_id' => 'integer',
    ];

    /** The folder above (none for a top folder). */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * The folders directly inside.
     *
     * @return HasMany<DocFolder, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * The documents whose home is this folder.
     *
     * @return HasMany<Document, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'folder_id');
    }

    /** The owner of a personal folder. */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return list<int> the ids from the root down to this folder */
    public function pathIds(): array
    {
        return array_values(array_map('intval', array_filter(explode('/', $this->path))));
    }
}
