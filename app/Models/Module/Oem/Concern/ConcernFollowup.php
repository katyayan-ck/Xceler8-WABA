<?php

declare(strict_types=1);

namespace App\Models\Module\Oem\Concern;

use App\Models\BaseModel;
use App\Models\User;
use App\Services\Sales\Concern\ConcernFollowupService;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One follow-up of a concern (DEC-302): remarks, the next follow-up date and time and files (`attachments` media
 * collection). `concern_page` names the concern's screen (pre / post / itc — Sales → Concern; svc — Service → Concern)
 * and `concern_id` its row. "Done by" = `created_by`, the date and time = `created_at`. Not data-scoped itself: it is read
 * only through its concern, which is. Written only by `ConcernFollowupService` (DEC-050).
 *
 * @property string $concern_page
 * @property int $concern_id
 * @property string $remarks
 * @property Carbon|null $next_followup_at
 */
class ConcernFollowup extends BaseModel
{
    protected $table = 'xlr8_oem_concern_followups';

    protected string $entityService = ConcernFollowupService::class;

    protected $fillable = ['concern_page', 'concern_id', 'remarks', 'next_followup_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return array_merge(parent::casts(), ['concern_id' => 'integer', 'next_followup_at' => 'datetime']);
    }

    /**
     * The user who added the follow-up ("Done by").
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
