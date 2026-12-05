<?php

namespace App\Models\Utilities\Noty;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-user inbox counters (`xlr8_utils_noty_master`), read by the mobile v1 unread-count endpoint.
 * NotifyService recomputes them after every inbox write (BUG-181: the model and the User accessor
 * the v1 controller and NotificationService called did not exist).
 *
 * @property mixed $user_id
 */
class NotificationsMaster extends Model
{
    protected $table = 'xlr8_utils_noty_master';

    protected $fillable = ['user_id', 'total_count', 'unread_count', 'created_by', 'updated_by'];

    protected $casts = ['total_count' => 'integer', 'unread_count' => 'integer'];

    /** The user the master row belongs to. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
