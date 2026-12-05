<?php

declare(strict_types=1);

namespace App\Models\Waba;

use App\Services\EnquiryReferenceService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One contact of a campaign and its delivery state (DEC-291; ported): PENDING → SENDING → SENT → DELIVERED → READ, or
 * FAILED / SKIPPED; `replied_at` when the customer answered (MOM 4). UNCONFIRMED: the send timed out (or the worker died),
 * so WhatsApp may or may not have the message; never re-sent automatically — the webhook reconciles it, or a user
 * re-queues it. A plain model (an engine log, no audit columns): campaigns can hold tens of thousands of rows. Written
 * only by `App\Services\Waba\WabaCampaignService`.
 *
 * @property int $id
 * @property string $campaign_code
 * @property string $phone digits with country code, no +
 * @property string|null $name
 * @property array<string, mixed>|null $data
 * @property string|null $enquiry_ref
 * @property string $status
 * @property string|null $claim_token
 * @property int $attempts
 * @property string|null $wa_message_id
 * @property string|null $error_code
 * @property string|null $error_message
 * @property Carbon|null $sent_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $read_at
 * @property Carbon|null $replied_at
 * @property Carbon|null $failed_at
 * @property-read WabaCampaign|null $campaign
 */
class WabaCampaignRecipient extends Model
{
    public const STATUSES = ['PENDING', 'SENDING', 'UNCONFIRMED', 'SENT', 'DELIVERED', 'READ', 'FAILED', 'SKIPPED'];

    /** Sent with every campaign message as biz_opaque_callback_data; Meta returns it in the status webhooks. */
    public const CALLBACK_PREFIX = 'waba-rcpt:';

    /** Delivery order: a webhook never moves a recipient backwards (READ may arrive before DELIVERED). */
    public const RANK = ['PENDING' => 0, 'SENDING' => 1, 'UNCONFIRMED' => 1, 'SENT' => 2, 'DELIVERED' => 3, 'READ' => 4, 'FAILED' => 5, 'SKIPPED' => 5];

    protected $table = 'xlr8_waba_campaign_recipients';

    /** @var list<string> */
    protected $fillable = [
        'campaign_code', 'phone', 'name', 'data', 'enquiry_ref', 'status', 'claim_token', 'attempts', 'wa_message_id',
        'error_code', 'error_message', 'sent_at', 'delivered_at', 'read_at', 'replied_at', 'failed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'data' => 'array',
            'attempts' => 'integer',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
            'replied_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    /** The enquiry page of the contact's enquiry (`enquiry_ref` XENQ-{id}), or null (DEC-291 phase 3). */
    public function enquiryUrl(): ?string
    {
        $id = $this->enquiry_ref ? app(EnquiryReferenceService::class)->fromReference($this->enquiry_ref) : null;

        return $id ? route('sales.enquiry.view', $id) : null;
    }

    /** @return BelongsTo<WabaCampaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(WabaCampaign::class, 'campaign_code', 'code');
    }

    /** Tabler badge colour of the status. */
    public function statusTone(): string
    {
        return match ($this->status) {
            'READ' => 'success',
            'DELIVERED' => 'teal',
            'SENT' => 'primary',
            'FAILED' => 'danger',
            'SKIPPED', 'UNCONFIRMED' => 'warning',
            default => 'secondary',
        };
    }

    /** The number as +CC…, for screens. */
    public function displayPhone(): string
    {
        return '+'.$this->phone;
    }
}
