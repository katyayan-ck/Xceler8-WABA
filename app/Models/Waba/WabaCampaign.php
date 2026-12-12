<?php

declare(strict_types=1);

namespace App\Models\Waba;

use App\Models\BaseModel;
use App\Services\KeywordValueService;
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
 * @property string|null $purpose_code keyword WABA_CAMPAIGN_PURPOSE (DEC-368; blank on older campaigns)
 * @property string $status
 * @property string|null $event_code DEC-370: the event of a date-wise event campaign (BOOKING_CONFIRMATION …), else null
 * @property string $contact_source EXCEL / PASTE / ENQUIRY / EVENT (DEC-370)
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

    /** Contact sources a user picks on the form; `EVENT` (DEC-370) is only written by the event messages. */
    public const SOURCES = ['EXCEL', 'PASTE', 'ENQUIRY'];

    /** DEC-370: the contact source of the date-wise event campaigns (booking confirmation, RC information …). */
    public const SOURCE_EVENT = 'EVENT';

    /** DEC-368: the keyword master of the campaign purposes (New Enquiry Generation, Follow-up, …). */
    public const PURPOSE_KEYWORD = 'WABA_CAMPAIGN_PURPOSE';

    /** DEC-368: the owner's order of the purposes in the lists; values added later follow, by name. */
    private const PURPOSE_ORDER = ['NEW_ENQUIRY', 'FOLLOW_UP', 'SERVICE_REMINDER', 'INSURANCE_RENEWAL', 'OFFER_EVENT'];

    protected $table = 'xlr8_waba_campaigns';

    /** @var list<string> */
    protected $fillable = [
        'code', 'account_code', 'template_code', 'name', 'purpose_code', 'event_code', 'status', 'contact_source', 'enquiry_filter_name', 'columns',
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

    /**
     * DEC-368: the campaign purposes, code => label (active keyword values, cached), in the owner's order.
     *
     *   WabaCampaign::purposes();   // ['NEW_ENQUIRY' => 'New Enquiry Generation', 'FOLLOW_UP' => 'Follow-up', …]
     *
     * @return array<string, string>
     */
    public static function purposes(): array
    {
        $all = KeywordValueService::getEnum(self::PURPOSE_KEYWORD);
        $first = array_intersect_key(array_flip(self::PURPOSE_ORDER), $all);
        $rest = array_diff_key($all, $first);
        asort($rest);

        return array_replace($first, $all, $rest);
    }

    /** DEC-368: the purpose's label, the stored code when the value is gone, or null when not set. */
    public function purposeLabel(): ?string
    {
        if (blank($this->purpose_code)) {
            return null;
        }

        return KeywordValueService::getEnum(self::PURPOSE_KEYWORD, false)[$this->purpose_code] ?? $this->purpose_code;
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
