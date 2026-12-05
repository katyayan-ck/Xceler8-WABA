<?php

declare(strict_types=1);

namespace App\Models\Waba;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A WhatsApp message template of one account (DEC-291; ported): created here (DRAFT → submitted → PENDING → APPROVED /
 * REJECTED) or imported by "Sync". Only APPROVED templates can be used in a campaign. Written only by
 * `App\Services\Waba\WabaTemplateService`.
 *
 * @property int $id
 * @property string $code business key, e.g. WT000001
 * @property string $account_code
 * @property string $name
 * @property string $language
 * @property string $category
 * @property string $parameter_format
 * @property string $header_type
 * @property string|null $header_text
 * @property string|null $header_example
 * @property string|null $header_media_path
 * @property string|null $header_handle
 * @property string $body_text
 * @property array<int, string>|null $body_examples
 * @property string|null $footer_text
 * @property array<int, array<string, mixed>>|null $buttons
 * @property string|null $meta_template_id
 * @property string $status
 * @property string|null $rejection_reason
 * @property array<int, mixed>|null $meta_components
 * @property-read WabaAccount|null $account
 */
class WabaTemplate extends BaseModel
{
    public const CATEGORIES = ['MARKETING', 'UTILITY', 'AUTHENTICATION'];

    public const HEADER_TYPES = ['NONE', 'TEXT', 'IMAGE', 'VIDEO', 'DOCUMENT'];

    public const MEDIA_HEADERS = ['IMAGE', 'VIDEO', 'DOCUMENT'];

    public const BUTTON_TYPES = ['QUICK_REPLY', 'URL', 'PHONE_NUMBER'];

    public const STATUSES = ['DRAFT', 'PENDING', 'APPROVED', 'REJECTED', 'PAUSED', 'DISABLED'];

    protected $table = 'xlr8_waba_templates';

    /** @var list<string> */
    protected $fillable = [
        'code', 'account_code', 'name', 'language', 'category', 'parameter_format', 'header_type', 'header_text',
        'header_example', 'header_media_path', 'header_handle', 'body_text', 'body_examples', 'footer_text', 'buttons',
        'meta_template_id', 'status', 'rejection_reason', 'meta_components', 'submitted_at', 'synced_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'body_examples' => 'array',
            'buttons' => 'array',
            'meta_components' => 'array',
            'submitted_at' => 'datetime',
            'synced_at' => 'datetime',
        ]);
    }

    /** @return BelongsTo<WabaAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(WabaAccount::class, 'account_code', 'code');
    }

    /** The header carries a photo, video or document. */
    public function hasMediaHeader(): bool
    {
        return in_array($this->header_type, self::MEDIA_HEADERS, true);
    }

    /** Can be edited and (re)submitted: never sent yet, or rejected. */
    public function isEditable(): bool
    {
        return in_array($this->status, ['DRAFT', 'REJECTED'], true);
    }

    /** Tabler badge colour of the status. */
    public function statusTone(): string
    {
        return match ($this->status) {
            'APPROVED' => 'success',
            'PENDING' => 'warning',
            'REJECTED', 'DISABLED' => 'danger',
            'PAUSED' => 'orange',
            default => 'secondary',
        };
    }
}
