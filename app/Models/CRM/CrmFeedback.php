<?php

namespace App\Models\CRM;

use App\Models\BaseModel;
use App\Models\Traits\HasCommunications;
use App\Models\Traits\HasDataScope;
use App\Models\Traits\HasDocuments;
use App\Models\User;
use App\Services\Sales\Feedback\CrmFeedbackService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One CRM feedback call (DEC-148): the survey answers when the customer was reached (`call_outcome` CONNECTED), else
 * the attempt. Surveys and their branching live in `config/crm_feedback.php`; a rating below Excellent on the enquiry /
 * test-drive surveys opens a pre-sales concern (`concern`, `concern_status` OPEN → CLOSED). Written only through
 * CrmFeedbackService; scoped by the branch / location copied from the enquiry or booking.
 *
 * @property int $id
 * @property string $survey
 * @property string $subject_type
 * @property int $subject_id
 * @property ?string $subject_ref
 * @property ?string $customer_name
 * @property ?string $mobile
 * @property ?string $branch_code
 * @property ?string $location_code
 * @property string $call_outcome
 * @property ?string $rating
 * @property ?int $nps_score
 * @property ?string $nps_category
 * @property ?string $satisfaction
 * @property ?array<int, string> $reasons
 * @property ?string $referral_name
 * @property ?string $referral_mobile
 * @property ?string $referral_email
 * @property ?string $referral_model
 * @property ?string $remarks
 * @property bool $concern
 * @property ?string $concern_status
 * @property ?string $concern_remarks
 * @property mixed $concern_closed_at
 * @property ?int $concern_closed_by
 * @property int $user_id
 * @property mixed $answered_at
 * @property int $survey_version
 * @property-read User|null $user
 */
class CrmFeedback extends BaseModel
{
    use HasCommunications, HasDataScope, HasDocuments;   // DEC-163: a concern's remarks, calls and documents

    protected $table = 'xlr8_crm_feedback';

    protected string $entityService = CrmFeedbackService::class;

    protected $fillable = ['survey', 'subject_type', 'subject_id', 'subject_ref', 'customer_name', 'mobile', 'branch_code', 'location_code',
        'call_outcome', 'rating', 'nps_score', 'nps_category', 'satisfaction', 'reasons', 'referral_name', 'referral_mobile', 'referral_email',
        'referral_model', 'remarks', 'concern', 'concern_status', 'concern_remarks', 'concern_closed_at', 'concern_closed_by', 'user_id',
        'answered_at', 'survey_version'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return array_merge(parent::casts(), ['reasons' => 'array', 'concern' => 'boolean', 'nps_score' => 'integer', 'answered_at' => 'datetime',
            'concern_closed_at' => 'datetime', 'subject_id' => 'integer', 'user_id' => 'integer', 'survey_version' => 'integer']);
    }

    /** Who may read the concern's timeline and documents: `sls.cncn.vw` holders (entity CONCERN, DEC-163). */
    public function chatCanView(int $userId): bool
    {
        return (bool) User::query()->find($userId)?->can('sls.cncn.vw');
    }

    /** Who may add remarks / files: `sls.cncn.ed` holders, while the concern exists (DEC-163). */
    public function chatCanRemark(int $userId): bool
    {
        return (bool) $this->concern && (bool) User::query()->find($userId)?->can('sls.cncn.ed');
    }

    /** Title of the concern's conversation. */
    protected function getCommMasterTitle(): string
    {
        return 'Concern — '.$this->subject_ref;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Calls that reached the customer (the survey was taken).
     *
     * @param  Builder<CrmFeedback>  $query
     * @return Builder<CrmFeedback>
     */
    public function scopeAnswered(Builder $query): Builder
    {
        return $query->where('call_outcome', 'CONNECTED');
    }
}
