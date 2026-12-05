<?php

declare(strict_types=1);

namespace App\Models\Waba;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Inbox: one WhatsApp message of a conversation (DEC-291; ported) — inbound (webhook) or outbound (inbox reply, inbox
 * template, campaign send). Stored once per account, direction and WhatsApp message id (unique key). An engine log:
 * written only by `App\Services\Waba\WabaInboxService`.
 *
 * @property int $id
 * @property string $conversation_code
 * @property string $account_code
 * @property string $direction IN / OUT
 * @property string $type
 * @property string|null $body
 * @property string|null $media_id
 * @property string|null $media_mime
 * @property string|null $media_name
 * @property string|null $wa_message_id
 * @property string $status
 * @property string|null $error_message
 * @property string|null $campaign_code
 * @property string|null $template_name
 * @property string|null $sent_by users.username
 * @property array<string, mixed>|null $payload
 * @property-read WabaConversation|null $conversation
 * @property-read WabaCampaign|null $campaign
 */
class WabaMessage extends Model
{
    public const MEDIA_TYPES = ['image', 'video', 'audio', 'document', 'sticker'];

    /** Delivery order of outbound statuses (never move backwards). */
    public const RANK = ['SENT' => 1, 'DELIVERED' => 2, 'READ' => 3, 'FAILED' => 4];

    protected $table = 'xlr8_waba_messages';

    /** @var list<string> */
    protected $fillable = [
        'conversation_code', 'account_code', 'direction', 'type', 'body', 'media_id', 'media_mime', 'media_name',
        'wa_message_id', 'status', 'error_message', 'campaign_code', 'template_name', 'sent_by', 'payload',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    /** @return BelongsTo<WabaConversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(WabaConversation::class, 'conversation_code', 'code');
    }

    /** @return BelongsTo<WabaCampaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(WabaCampaign::class, 'campaign_code', 'code')->withTrashed();
    }

    /** A photo, video, audio, document or sticker with a downloadable media id. */
    public function isMedia(): bool
    {
        return in_array($this->type, self::MEDIA_TYPES, true) && $this->media_id !== null;
    }

    /** One line for the conversation list. */
    public function preview(): string
    {
        $label = match ($this->type) {
            'image' => '📷 Photo', 'video' => '🎥 Video', 'audio' => '🎤 Audio', 'document' => '📄 '.($this->media_name ?: 'Document'),
            'sticker' => 'Sticker', 'location' => '📍 Location', 'template' => '📢 '.($this->template_name ?? 'Template'),
            default => null,
        };
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $this->body));
        $line = $label && $text !== '' && $this->type !== 'template' ? $label.': '.$text : ($text !== '' ? $text : (string) $label);

        return mb_substr($line, 0, 250);
    }
}
