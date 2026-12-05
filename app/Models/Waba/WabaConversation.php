<?php

declare(strict_types=1);

namespace App\Models\Waba;

use App\Models\CRM\Enquiry;
use App\Models\User;
use App\Services\EnquiryReferenceService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Inbox: the chat between one WhatsApp account and one customer number (DEC-291; ported). Linked to the customer's
 * enquiry by `enquiry_ref` (XENQ-{id}) (MOM 4: one enquiry per number) and to the campaign answered. Internal notes and @mentions
 * about the customer are platform Chat remarks on this record (entity `WA_CHAT`, `config/platform.php`). Written only by
 * `App\Services\Waba\WabaInboxService`.
 *
 * @property int $id
 * @property string $code business key, e.g. WV00000001
 * @property string $account_code
 * @property string $phone digits with country code, no +
 * @property string|null $name WhatsApp profile name
 * @property string|null $enquiry_ref
 * @property string|null $campaign_code
 * @property string|null $link_status LINKED / UNMATCHED / ERROR
 * @property string|null $link_kind FRESH / EXISTING (MOM 4)
 * @property string|null $link_note
 * @property string|null $last_message_preview
 * @property string|null $last_direction IN / OUT
 * @property Carbon|null $last_message_at
 * @property Carbon|null $last_inbound_at
 * @property int $unread_count
 * @property-read WabaAccount|null $account
 * @property-read WabaCampaign|null $campaign
 */
class WabaConversation extends Model
{
    use SoftDeletes;

    /** WhatsApp's customer-service window: free-form messages only this long after the customer's last message. */
    public const WINDOW_HOURS = 24;

    protected $table = 'xlr8_waba_conversations';

    /** @var list<string> */
    protected $fillable = [
        'code', 'account_code', 'phone', 'name', 'enquiry_ref', 'campaign_code', 'link_status', 'link_kind', 'link_note',
        'last_message_preview', 'last_direction', 'last_message_at', 'last_inbound_at', 'unread_count',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'last_inbound_at' => 'datetime',
            'unread_count' => 'integer',
        ];
    }

    /** @return BelongsTo<WabaAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(WabaAccount::class, 'account_code', 'code')->withTrashed();
    }

    /** @return BelongsTo<WabaCampaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(WabaCampaign::class, 'campaign_code', 'code')->withTrashed();
    }

    /** The linked enquiry (`enquiry_ref` = XENQ-{id}), or null. */
    public function enquiry(): ?Enquiry
    {
        return $this->enquiry_ref ? Enquiry::resolveByAnyReference($this->enquiry_ref) : null;
    }

    /** @return HasMany<WabaMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(WabaMessage::class, 'conversation_code', 'code');
    }

    /** The enquiry's page, or null when not linked. */
    public function enquiryUrl(): ?string
    {
        $id = $this->enquiry_ref ? app(EnquiryReferenceService::class)->fromReference($this->enquiry_ref) : null;

        return $id ? route('sales.enquiry.view', $id) : null;
    }

    /** Free-form replies are allowed (the customer wrote in the last 24 hours). */
    public function windowOpen(): bool
    {
        return $this->last_inbound_at !== null && $this->last_inbound_at->gt(now()->subHours(self::WINDOW_HOURS));
    }

    /** When the window closes (null when closed). */
    public function windowEndsAt(): ?Carbon
    {
        return $this->windowOpen() ? $this->last_inbound_at?->copy()->addHours(self::WINDOW_HOURS) : null;
    }

    /** The profile name, else the number. */
    public function displayName(): string
    {
        return $this->name ?: '+'.$this->phone;
    }

    /** Two letters for the avatar. */
    public function initials(): string
    {
        if (! $this->name) {
            return '#';
        }
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];

        return mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1).mb_substr($parts[1] ?? '', 0, 1));
    }

    /** Platform Chat: who may read the internal notes of this chat (the inbox right). */
    public function chatCanView(int $userId): bool
    {
        return (bool) User::query()->find($userId)?->can('waba.winb.mg');
    }
}
