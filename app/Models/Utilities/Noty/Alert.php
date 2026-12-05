<?php

namespace App\Models\Utilities\Noty;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An in-app alert (inbox kind A) with a severity (info / warning / critical).
 *
 * @property mixed $description
 * @property mixed $is_sent_via_fcm
 * @property mixed $payload
 * @property mixed $reference_id
 * @property mixed $reference_type
 * @property mixed $severity
 * @property mixed $title
 * @property mixed $user_id
 * @property mixed $is_read
 * @property mixed $read_at
 * @property mixed $created_at
 */
class Alert extends BaseModel
{
    protected $table = 'xlr8_utils_noty_alert';

    protected $fillable = [
        'user_id',
        'sender_id',
        'severity',
        'title',
        'description',
        'reference_type',
        'reference_id',
        'is_read',
        'read_at',
        'is_sent_via_fcm',
        'sent_at',
        'payload',
        'metadata',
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

    /** The alert's recipient. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The user who caused the alert.
     *
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    // ========== SCOPES ==========

    /** Only unread alerts. */
    public function scopeUnread($query)
    {
        return $query->where('is_read', false);
    }

    /** Alerts of one severity. */
    public function scopeBySeverity($query, string $severity)
    {
        return $query->where('severity', $severity);
    }

    /** Only critical alerts. */
    public function scopeCritical($query)
    {
        return $query->where('severity', 'critical');
    }

    /** Only warnings. */
    public function scopeWarning($query)
    {
        return $query->where('severity', 'warning');
    }

    /** Only informational alerts. */
    public function scopeInfo($query)
    {
        return $query->where('severity', 'info');
    }

    /** Alerts of one recipient. */
    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    /** Alerts from the last $days days. */
    public function scopeRecent($query, int $days = 7)
    {
        return $query->where('created_at', '>=', now()->subDays($days));
    }

    // ========== METHODS ==========

    /** Whether the alert is critical. */
    public function isCritical(): bool
    {
        return $this->severity === 'critical';
    }

    /** The alert's deep link from its payload, or null. */
    public function getDeepLink(): ?string
    {
        return $this->payload['deep_link'] ?? null;
    }
}
