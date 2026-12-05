<?php

declare(strict_types=1);

namespace App\Models\Waba;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A WhatsApp campaign (DEC-291; ported): one approved template sent to a contact list — a saved enquiry filter, an Excel
 * upload or pasted numbers. DRAFT → (SCHEDULED →) RUNNING → COMPLETED; CANCELLED / FAILED stop it. Counters (incl.
 * `replied_count`, MOM 4) are refreshed from the recipients. Written only by `App\Services\Waba\WabaCampaignService`.
 *
 * @property int $id
 * @property string $code business key, e.g. WC2026000001 (also the campaign id stored on the enquiries it opens)
 * @property string $account_code
 * @property string $template_code
 * @property string $name
 * @property string $status
 * @property string $contact_source EXCEL / PASTE / ENQUIRY
 * @property string|null $enquiry_filter_name
 * @property array<int, string>|null $columns
 * @property array<string, array<string, mixed>>|null $variable_map
 * @property string|null $header_media_url
 * @property string|null $header_media_id
 * @property string|null $header_media_name
 * @property Carbon|null $scheduled_at
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property int $total_count
 * @property int $sent_count
 * @property int $delivered_count
 * @property int $read_count
 * @property int $replied_count
 * @property int $failed_count
 * @property int $skipped_count
 * @property int $invalid_count
 * @property string|null $last_error
 * @property-read WabaAccount|null $account
 * @property-read WabaTemplate|null $template
 */
class WabaCampaign extends BaseModel
{
    public const STATUSES = ['DRAFT', 'SCHEDULED', 'RUNNING', 'COMPLETED', 'CANCELLED', 'FAILED'];

    public const SOURCES = ['EXCEL', 'PASTE', 'ENQUIRY'];

    protected $table = 'xlr8_waba_campaigns';

    /** @var list<string> */
    protected $fillable = [
        'code', 'account_code', 'template_code', 'name', 'status', 'contact_source', 'enquiry_filter_name', 'columns',
        'variable_map', 'header_media_url', 'header_media_id', 'header_media_name', 'scheduled_at', 'started_at',
        'completed_at', 'total_count', 'sent_count', 'delivered_count', 'read_count', 'replied_count', 'failed_count',
        'skipped_count', 'invalid_count', 'last_error',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'columns' => 'array',
            'variable_map' => 'array',
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ]);
    }

    /** @return BelongsTo<WabaAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(WabaAccount::class, 'account_code', 'code')->withTrashed();
    }

    /** @return BelongsTo<WabaTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(WabaTemplate::class, 'template_code', 'code')->withTrashed();
    }

    /** @return HasMany<WabaCampaignRecipient, $this> */
    public function recipients(): HasMany
    {
        return $this->hasMany(WabaCampaignRecipient::class, 'campaign_code', 'code');
    }

    /** Mapping, header media and contacts can still change. */
    public function isEditable(): bool
    {
        return $this->status === 'DRAFT';
    }

    /** Can be launched now or scheduled. */
    public function canLaunch(): bool
    {
        return in_array($this->status, ['DRAFT', 'SCHEDULED'], true);
    }

    /** Can be stopped. */
    public function canCancel(): bool
    {
        return in_array($this->status, ['SCHEDULED', 'RUNNING'], true);
    }

    /** Share of the recipients already handled (sent, failed or skipped), 0–100. */
    public function progress(): int
    {
        if ($this->total_count === 0) {
            return 0;
        }

        return (int) min(100, round(($this->sent_count + $this->failed_count + $this->skipped_count) * 100 / $this->total_count));
    }

    /** A share of the sent messages, 0–100 (delivered / read / replied %). */
    public function rate(int $count): int
    {
        return $this->sent_count > 0 ? (int) round($count * 100 / $this->sent_count) : 0;
    }

    /** Tabler badge colour of the status. */
    public function statusTone(): string
    {
        return match ($this->status) {
            'COMPLETED' => 'success',
            'RUNNING' => 'primary',
            'SCHEDULED' => 'info',
            'FAILED' => 'danger',
            'CANCELLED' => 'warning',
            default => 'secondary',
        };
    }
}
