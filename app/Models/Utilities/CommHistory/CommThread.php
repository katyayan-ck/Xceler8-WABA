<?php

namespace App\Models\Utilities\CommHistory;

use App\Models\BaseModel;
use App\Models\User;
use App\Models\Utilities\KeyValue\Keyvalue;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Kalnoy\Nestedset\NodeTrait;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * One timeline entry: an EVENT (system) or a REMARK (user), possibly a reply, with its actor, action and attachments.
 *
 * @property mixed $actor_id
 * @property mixed $body
 * @property mixed $created_at
 * @property mixed $edited_at
 * @property mixed $extra_data
 * @property mixed $is_internal
 * @property mixed $kind
 * @property mixed $parent_id
 * @property mixed $title
 */
class CommThread extends BaseModel implements HasMedia
{
    use InteractsWithMedia, NodeTrait;

    protected $table = 'xlr8_utils_comm_thread';

    protected $fillable = ['comm_master_id', 'parent_id', 'actor_id', 'action_id', 'title', 'body', 'extra_data'];

    protected $casts = ['extra_data' => 'array', 'is_internal' => 'boolean', 'edited_at' => 'datetime'];

    /**
     * The timeline the entry belongs to.
     *
     * @return BelongsTo<CommMaster, $this>
     */
    public function master(): BelongsTo
    {
        return $this->belongsTo(CommMaster::class, 'comm_master_id');
    }

    /** Replies to this entry. */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** The user who wrote / caused the entry. */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** The look-up value naming the action (ENTITY_ACTIONS). */
    public function action(): BelongsTo
    {
        return $this->belongsTo(Keyvalue::class, 'action_id');
    }

    /** The entry's `attachments` collection. */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('attachments')
            ->useDisk('public')
            ->acceptsMimeTypes(['image/*', 'application/pdf', 'audio/*', 'video/*']);
    }
}
