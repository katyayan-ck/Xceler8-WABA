<?php

namespace App\Models;

use App\Models\Traits\HasColumnTransformations;
use App\Services\IAM\ImpersonationService;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Base of every domain model: soft deletes with the actor, created_by / updated_by stamping from the backpack guard, media collections, column transforms (DEC-050) and generic scopes.
 *
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 */
abstract class BaseModel extends Model implements HasMedia
{
    use CrudTrait,
        HasColumnTransformations,
        HasFactory,
        InteractsWithMedia,
        SoftDeletes;

    protected $guarded = ['id'];

    public $timestamps = true;

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
        'extra_data' => 'array',
        'is_active' => 'boolean',
    ];

    protected $appends = [];

    protected $hidden = [];

    protected array $columnTransformations = [];

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            $userId = self::resolveActorId();

            if ($userId && empty($model->created_by)) {
                $model->created_by = $userId;
            }

            if ($userId && empty($model->updated_by)) {
                $model->updated_by = $userId;
            }
        });

        static::updating(function (self $model): void {
            $userId = self::resolveActorId();

            if ($userId) {
                $model->updated_by = $userId;
            }
        });

        static::deleting(function (self $model): void {
            if ($model->isForceDeleting()) {
                return;
            }

            $userId = self::resolveActorId();

            if ($userId) {
                $model->deleted_by = $userId;
                $model->saveQuietly();
            }
        });

        static::restoring(function (self $model): void {
            $model->deleted_by = null;
            $model->saveQuietly();
        });
    }

    protected static function resolveActorId(): ?int
    {
        // DEC-117: while a superadmin uses "Login As", writes are theirs, never the impersonated user's (checked first:
        // it is null without a switch, e.g. in queue workers and the console)
        $real = app(ImpersonationService::class)->realUserId();
        if ($real !== null) {
            return $real;
        }

        if (app()->runningInConsole()) {
            // BUG-338 / DEC-234: a queued import runs as its uploader (QueuedAudit::run() signs them in on the backpack
            // guard for the job), so their rows name them; any other console work stays the system user
            return auth(backpack_guard_name())->id() ?? config('app.system_user_id');
        }

        // Admin users authenticate on Backpack's own guard, which auth() (the default
        // 'web' guard) doesn't see here — without this, every admin-panel write was
        // stamped as user 1.
        return auth(backpack_guard_name())->id() ?? auth()->id() ?? 1;
    }

    /** Storage format of date columns (`Y-m-d H:i:s`, IST — DEC-046). */
    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s';
    }

    protected function serializeDate(\DateTimeInterface $date): string
    {
        return Carbon::instance($date)->toIso8601String();
    }

    /** The user who created the row (`created_by`). */
    public function createdByUser()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The user who last updated the row (`updated_by`). */
    public function updatedByUser()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** The user who soft-deleted the row (`deleted_by`). */
    public function deletedByUser()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /** The default `documents` media collection (PDF, images, Office files) every model inherits. */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('documents')
            ->acceptsMimeTypes([
                'application/pdf',
                'image/jpeg',
                'image/png',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ])
            ->useDisk('public');

        $this->addMediaCollection('photos')
            ->acceptsMimeTypes([
                'image/jpeg',
                'image/png',
                'image/gif',
                'image/webp',
            ])
            ->useDisk('public');

        $this->addMediaCollection('attachments')
            ->useDisk('public');
    }

    /** Only rows with `is_active` = true. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Only rows with `is_active` = false. */
    public function scopeInactive(Builder $query): Builder
    {
        return $query->where('is_active', false);
    }

    /** Only soft-deleted rows. */
    public function scopeOnlyTrashed(Builder $query): Builder
    {
        return $query->withTrashed()->whereNotNull('deleted_at');
    }

    /** Live and soft-deleted rows. */
    public function scopeIncludingTrashed(Builder $query): Builder
    {
        return $query->withTrashed();
    }

    /** Newest first (by `created_at`). */
    public function scopeNewest(Builder $query): Builder
    {
        return $query->orderByDesc('created_at');
    }

    /** Oldest first (by `created_at`). */
    public function scopeOldest(Builder $query): Builder
    {
        return $query->orderBy('created_at');
    }

    /** Rows whose $column lies between $from and $to (inclusive). */
    public function scopeDateRange(Builder $query, string $column, $from, $to): Builder
    {
        return $query->whereBetween($column, [$from, $to]);
    }

    /** Rows created by the user. */
    public function scopeCreatedBy(Builder $query, int $userId): Builder
    {
        return $query->where('created_by', $userId);
    }

    /** Rows last updated by the user. */
    public function scopeUpdatedBy(Builder $query, int $userId): Builder
    {
        return $query->where('updated_by', $userId);
    }

    /** Rows soft-deleted by the user (trashed rows included). */
    public function scopeDeletedBy(Builder $query, int $userId): Builder
    {
        return $query->withTrashed()->where('deleted_by', $userId);
    }

    /** "3 hours ago" for the creation time. */
    public function getCreatedAtForHumans(): string
    {
        return $this->created_at->diffForHumans();
    }

    /** "3 hours ago" for the last update. */
    public function getUpdatedAtForHumans(): string
    {
        return $this->updated_at->diffForHumans();
    }

    /** Whether the row was created within the last $minutes. */
    public function isRecentlyCreated(int $minutes = 5): bool
    {
        return now()->diffInMinutes($this->created_at) <= $minutes;
    }

    /** Whether the row was updated within the last $minutes. */
    public function isRecentlyUpdated(int $minutes = 5): bool
    {
        return now()->diffInMinutes($this->updated_at) <= $minutes;
    }

    /** When (ISO 8601) and by whom the row was created. */
    public function getCreationDetails(): array
    {
        return [
            'created_at' => $this->created_at?->toIso8601String(),
            'created_by_id' => $this->created_by,
            'created_by_name' => $this->createdByUser->display_name ?? 'System',
        ];
    }

    /** When (ISO 8601) and by whom the row was last updated. */
    public function getUpdateDetails(): array
    {
        return [
            'updated_at' => $this->updated_at?->toIso8601String(),
            'updated_by_id' => $this->updated_by,
            'updated_by_name' => $this->updatedByUser->display_name ?? 'System',
        ];
    }

    /** When and by whom the row was soft-deleted, or null when it is live. */
    public function getDeletionDetails(): ?array
    {
        if (! $this->deleted_at) {
            return null;
        }

        return [
            'deleted_at' => $this->deleted_at->toIso8601String(),
            'deleted_by_id' => $this->deleted_by,
            'deleted_by_name' => $this->deletedByUser->display_name ?? 'System',
        ];
    }

    /** Creation, update and deletion details together. */
    public function getAllAuditDetails(): array
    {
        return [
            'created' => $this->getCreationDetails(),
            'updated' => $this->getUpdateDetails(),
            'deleted' => $this->getDeletionDetails(),
        ];
    }

    /** Whether the row is soft-deleted now. */
    public function isSoftDeleted(): bool
    {
        return $this->trashed();
    }

    /** Whether the row carries a `deleted_by` (deleted at some point, possibly restored). */
    public function wasEverDeleted(): bool
    {
        return $this->deleted_by !== null;
    }
}
