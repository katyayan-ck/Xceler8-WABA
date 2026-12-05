<?php

namespace App\Models\Utilities\Noty;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An in-app notification (inbox kind N), with priority, payload (deep link, action) and FCM delivery flags.
 *
 * @property mixed $kind
 * @property mixed $payload
 * @property mixed $type
 * @property mixed $user_id
 * @property mixed $title
 * @property mixed $description
 * @property mixed $category
 * @property mixed $priority
 * @property mixed $reference_type
 * @property mixed $reference_id
 * @property mixed $is_read
 * @property mixed $read_at
 * @property mixed $is_sent_via_fcm
 * @property mixed $sent_at
 * @property mixed $created_at
 */
class Notification extends BaseModel
{
    protected $table = 'xlr8_utils_noty_notification';

    protected $fillable = [
        'user_id',
        'sender_id',
        'type',
        'title',
        'description',
        'reference_type',
        'reference_id',
        'is_read',
        'read_at',
        'is_sent_via_fcm',
        'sent_at',
        'priority',
        'category',
        'payload',
        'metadata',
        'kind',
        'dispatch_id',
        'archived_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_read' => 'boolean',
        'is_sent_via_fcm' => 'boolean',
        'payload' => 'array',
        'metadata' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
        'read_at' => 'datetime',
        'sent_at' => 'datetime',
        'archived_at' => 'datetime',
    ];

    // ========== RELATIONSHIPS ==========

    /**
     * The notification's recipient.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The user who caused it.
     *
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    // ========== SCOPES ==========

    /** Only unread notifications. */
    public function scopeUnread($query)
    {
        return $query->where('is_read', false);
    }

    /** Only read notifications. */
    public function scopeRead($query)
    {
        return $query->where('is_read', true);
    }

    /** Notifications of one type. */
    public function scopeByType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /** Notifications of one category (the API's `category` filter called this scope before it existed, DEC-161). */
    public function scopeByCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    /** Notifications of one priority. */
    public function scopeByPriority($query, string $priority)
    {
        return $query->where('priority', $priority);
    }

    /** Notifications from the last $days days. */
    public function scopeRecent($query, int $days = 7)
    {
        return $query->where('created_at', '>=', now()->subDays($days));
    }

    /** Notifications of one recipient. */
    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    /** Notifications already pushed via FCM. */
    public function scopeSentViaFCM($query)
    {
        return $query->where('is_sent_via_fcm', true);
    }

    /** Notifications not pushed yet. */
    public function scopeNotSentViaFCM($query)
    {
        return $query->where('is_sent_via_fcm', false);
    }

    // ========== METHODS ==========

    /** The deep link from the payload, or null. */
    public function getDeepLink(): ?string
    {
        if (! $this->payload || ! isset($this->payload['deep_link'])) {
            return null;
        }

        return $this->payload['deep_link'];
    }

    /** The action from the payload, or null. */
    public function getAction(): ?string
    {
        if (! $this->payload || ! isset($this->payload['action'])) {
            return null;
        }

        return $this->payload['action'];
    }
}
