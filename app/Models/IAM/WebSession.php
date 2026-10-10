<?php

namespace App\Models\IAM;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One signed-in browser of a user (to-do S9, DEC-107): the SHA-256 of its session id, IP, browser / OS label and last
 * use. Written only by `App\Services\IAM\WebSessionService`; listed on My account → Security.
 *
 * @property int $id
 * @property int $user_id
 * @property string $session_hash
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $device_label
 * @property Carbon|null $last_active_at
 * @property Carbon|null $signed_out_at
 */
class WebSession extends BaseModel
{
    protected $table = 'xlr8_iam_web_session';

    protected $fillable = [
        'user_id',
        'session_hash',
        'ip_address',
        'user_agent',
        'device_label',
        'last_active_at',
        'signed_out_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'last_active_at' => 'datetime',
            'signed_out_at' => 'datetime',
        ]);
    }

    /**
     * The user this browser is signed in as.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Sessions still signed in (not signed out from the Sessions card).
     *
     * @param  Builder<WebSession>  $query
     * @return Builder<WebSession>
     */
    public function scopeSignedIn(Builder $query): Builder
    {
        return $query->whereNull('signed_out_at');
    }
}
