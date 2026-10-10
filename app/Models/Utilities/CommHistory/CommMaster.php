<?php

namespace App\Models\Utilities\CommHistory;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/** A record's timeline master (Chat, DEC-061): one per record (`entityable`), holding its event / remark threads. */
class CommMaster extends BaseModel implements HasMedia
{
    use InteractsWithMedia;

    protected $table = 'xlr8_utils_comm_master';

    protected $fillable = ['entityable_type', 'entityable_id', 'title', 'description', 'status_id', 'action_id', 'extra_data'];

    protected $casts = ['extra_data' => 'array'];

    /** The record this timeline belongs to. */
    public function entityable(): MorphTo
    {
        return $this->morphTo();
    }

    /** Every thread (event or remark) of the timeline. */
    public function threads(): HasMany
    {
        return $this->hasMany(CommThread::class, 'comm_master_id');
    }

    /** Top-level threads with their replies loaded. */
    public function rootThreads(): HasMany
    {
        return $this->threads()->whereNull('parent_id')->with('children');
    }

    /** The timeline's `master_attachments` collection. */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('master_attachments')->useDisk('public');
    }
}
