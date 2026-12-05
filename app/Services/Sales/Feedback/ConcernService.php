<?php

declare(strict_types=1);

namespace App\Services\Sales\Feedback;

use App\Models\Admin\Designation;
use App\Models\CRM\CrmFeedback;
use App\Models\CRM\Enquiry;
use App\Models\CRM\TestDrive;
use App\Models\Module\Booking\Booking;
use App\Models\User;
use App\Services\OrgService;
use App\Support\Facades\Chat;
use App\Support\Result;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;

/**
 * Internal concerns raised by CRM feedback calls (DEC-163): the lists per stage, what a concern page shows (the
 * questions and answers, the consultant and the upline) and remarks. Concerns are `xlr8_crm_feedback` rows with
 * `concern = 1`; opening and closing them is `CrmFeedbackService` (the only writer). Remarks, files and call
 * recordings live on the concern's Chat / Docs timeline (entity CONCERN in `config/platform.php`).
 *
 *   $page = app(ConcernService::class)->list('ENQUIRY', 'OPEN', '');      // oldest open concern first
 *   $people = app(ConcernService::class)->people($concern);             // ['consultant' => [...]|null, 'upline' => [...]]
 */
class ConcernService
{
    /** Status filters of the lists; OPEN is the default. */
    public const FILTERS = ['OPEN', 'CLOSED_SATISFIED', 'CLOSED_DISSATISFIED', 'ALL'];

    /**
     * The concerns of one survey for the signed-in user (data scope applies): open ones oldest first, closed ones most
     * recently closed first; `$search` matches the reference, customer name or mobile.
     *
     * @return LengthAwarePaginator<int, CrmFeedback>
     */
    public function list(string $survey, string $status = 'OPEN', string $search = '', int $perPage = 50): LengthAwarePaginator
    {
        $status = in_array($status, self::FILTERS, true) ? $status : 'OPEN';

        return CrmFeedback::query()->with('user')
            ->where('concern', true)
            ->where('survey', $survey)
            ->when($status !== 'ALL', fn (Builder $q) => $q->where('concern_status', $status))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('subject_ref', 'like', "%{$search}%")
                ->orWhere('customer_name', 'like', "%{$search}%")->orWhere('mobile', 'like', "%{$search}%")))
            ->orderByRaw("concern_status = 'OPEN' desc")
            ->orderByRaw("case when concern_status = 'OPEN' then answered_at end asc")
            ->orderByDesc('concern_closed_at')
            ->paginate($perPage)->withQueryString();
    }

    /** Open concerns per survey, for the menu / list badges. @return array<string, int> */
    public function openCounts(): array
    {
        return CrmFeedback::query()->where('concern', true)->where('concern_status', 'OPEN')
            ->selectRaw('survey, count(*) as n')->groupBy('survey')->toBase()->pluck('n', 'survey')
            ->map(fn ($n) => (int) $n)->all();
    }

    /**
     * The survey as question / answer pairs, in the order the call asked them (English wording).
     *
     * @return list<array{question: string, answer: string}>
     */
    public function answers(CrmFeedback $concern): array
    {
        $definition = (array) config('crm_feedback.surveys.'.$concern->survey);
        $label = fn (array $list, ?string $code) => $code === null ? '' : (string) (($list[$code] ?? [$code])[0]);
        $reasons = fn () => implode(', ', array_map(fn ($code) => $label((array) ($definition['reasons'] ?? []), (string) $code), (array) $concern->reasons));
        $pairs = [];

        if (($definition['flow'] ?? null) === 'delivery') {
            $pairs[] = ['question' => (string) $definition['nps_question'][0],
                'answer' => $concern->nps_score === null ? '' : $concern->nps_score.' ('.ucfirst(strtolower((string) $concern->nps_category)).')'];
            $pairs[] = ['question' => (string) $definition['question'][0], 'answer' => $label((array) config('crm_feedback.satisfaction'), $concern->satisfaction)];
            if ($concern->referral_name) {
                $pairs[] = ['question' => (string) $definition['referral'][0],
                    'answer' => trim(implode(' · ', array_filter([$concern->referral_name, $concern->referral_mobile, $concern->referral_email, $concern->referral_model])))];
            }
        } elseif (($definition['flow'] ?? null) === 'rating') {
            $pairs[] = ['question' => (string) $definition['question'][0], 'answer' => $label((array) config('crm_feedback.ratings'), $concern->rating)];
        } else {
            $pairs[] = ['question' => (string) $definition['question'][0], 'answer' => $reasons()];
        }
        if ((array) $concern->reasons !== [] && ($definition['flow'] ?? null) !== 'reasons') {
            $pairs[] = ['question' => (string) config('crm_feedback.texts.sorry.0'), 'answer' => $reasons()];
        }
        if ($concern->remarks) {
            $pairs[] = ['question' => (string) config('crm_feedback.texts.additional.0'), 'answer' => (string) $concern->remarks];
        }

        return $pairs;
    }

    /**
     * The record's sales consultant and their upline (manager → … → GM), from the reporting chain.
     *
     * @return array{consultant: ?array{username: string, name: string, designation: string}, upline: list<array{username: string, name: string, designation: string}>}
     */
    public function people(CrmFeedback $concern): array
    {
        $username = $this->consultantUsername($concern);
        $user = $username ? User::query()->where('username', $username)->first() : null;
        if (! $user) {
            return ['consultant' => null, 'upline' => []];
        }
        $chain = OrgService::getUpline((string) $user->username);
        $codes = array_filter(array_merge([$user->employee?->designation_code], array_column($chain, 'designation_code')));
        $names = Designation::query()->whereIn('code', $codes)->pluck('name', 'code');
        $node = fn (string $username, ?string $name, ?string $designation) => [
            'username' => $username, 'name' => (string) $name, 'designation' => (string) ($names[$designation] ?? $designation ?? ''),
        ];

        return [
            'consultant' => $node((string) $user->username, $user->display_name, $user->employee?->designation_code),
            'upline' => array_map(fn (array $n) => $node((string) $n['username'], $n['display_name'] ?? null, $n['designation_code'] ?? null), $chain),
        ];
    }

    /** Add a remark (and an optional proof file) to a concern's timeline; `sls.cncn.ed` is checked by the model. */
    public function remark(CrmFeedback $concern, ?string $body, ?UploadedFile $file, User $by): Result
    {
        if (! $concern->concern) {
            return Result::fail('NOT_A_CONCERN', __('feedback.messages.concern_not_open'));
        }
        if (trim((string) $body) === '' && ! $file) {
            return Result::fail('EMPTY', __('feedback.messages.remark_required'));
        }

        return Chat::remark($concern, (string) $body, $file, null, false, $by->id);
    }

    /** Days the concern has been open (to now, or to its closure). */
    public function ageDays(CrmFeedback $concern): int
    {
        $end = $concern->concern_closed_at ?? now();

        return (int) max(0, $concern->answered_at?->diffInDays($end) ?? 0);
    }

    /** Login (employee code) of the consultant on the feedback's record, when known. */
    private function consultantUsername(CrmFeedback $concern): ?string
    {
        return match ($concern->subject_type) {
            'ENQUIRY' => $this->enquiryConsultant(Enquiry::withoutDataScope()->find($concern->subject_id)),
            'TEST_DRIVE' => $this->testDriveConsultant(TestDrive::query()->withoutGlobalScopes()->find($concern->subject_id)),
            'BOOKING' => $this->bookingConsultant(Booking::withoutDataScope()->find($concern->subject_id)),
            default => null,
        };
    }

    private function enquiryConsultant(?Enquiry $enquiry): ?string
    {
        $code = trim((string) ($enquiry->x8_sc_code ?? ''));

        return $code !== '' ? $code : null;
    }

    private function testDriveConsultant(?TestDrive $testDrive): ?string
    {
        $enquiry = $testDrive?->enquiry_no ? Enquiry::withoutDataScope()->where('enquiry_no', $testDrive->enquiry_no)->first() : null;

        return $this->enquiryConsultant($enquiry) ?? (trim((string) ($testDrive->sc_code ?? '')) ?: null);
    }

    private function bookingConsultant(?Booking $booking): ?string
    {
        $person = trim((string) ($booking->consultant ?? ''));
        if ($person === '') {
            return null;
        }

        return User::query()->where('person_code', $person)->value('username')
            ?? (User::query()->where('username', $person)->exists() ? $person : null);
    }
}
