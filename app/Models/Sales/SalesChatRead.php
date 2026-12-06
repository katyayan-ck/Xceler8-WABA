<?php

declare(strict_types=1);

namespace App\Models\Sales;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * DEC-360: when a user last saw one tab (WA / TEAM) of a sales record's floating chat — the per-user unread count of
 * the chat bubble. A log-like row (no audit columns); written only by `App\Services\Sales\Chat\RecordChatService`.
 *
 * @property int $id
 * @property int $user_id
 * @property string $record_type
 * @property int $record_id
 * @property string $tab
 * @property Carbon $seen_at
 */
class SalesChatRead extends Model
{
    protected $table = 'xlr8_sales_chat_reads';

    protected $fillable = ['user_id', 'record_type', 'record_id', 'tab', 'seen_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'record_id' => 'integer', 'seen_at' => 'datetime'];
    }
}
