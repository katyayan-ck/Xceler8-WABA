<?php

declare(strict_types=1);

namespace App\Services\Sales\Feedback;

use App\Models\CRM\CrmFeedback;
use App\Models\User;
use App\Services\Platform\Notify\BusinessNotifier;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;
use App\Support\Facades\Chat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * CRM feedback calls — the only write path of `xlr8_crm_feedback` (DEC-050, DEC-148). `record()` stores one call on a
 * work-list record: the call outcome, and when the customer was reached the survey answers checked against the
 * survey's branching in `config/crm_feedback.php` (the same rules the page shows). Any answer outside the survey's
 * `no_concern` list opens a concern (DEC-163, owner 15-10: for a cancellation, any reason outside the three listed);
 * `closeConcern()` closes it with Satisfaction or Dissatisfaction and a remark; `ConcernService` handles the rest.
 *
 * @extends EntityService<CrmFeedback>
 */
class CrmFeedbackService extends EntityService
{
    /** Inject the subject resolver. */
    public function __construct(private readonly FeedbackSubjects $subjects) {}

    protected function model(): string
    {
        return CrmFeedback::class;
    }

    /** Field definitions of a feedback call. */
    public function fields(): array
    {
        return [
            Field::choice('survey', array_keys((array) config('crm_feedback.surveys')))->label(__('feedback.fields.survey'))->required()->immutable(),
            Field::choice('subject_type', ['ENQUIRY', 'TEST_DRIVE', 'BOOKING'])->label('Record type')->required()->immutable(),
            Field::integer('subject_id', 1)->label('Record')->required()->immutable(),
            Field::text('subject_ref', 60)->label(__('feedback.fields.reference'))->immutable(),
            Field::text('customer_name', 200)->label(__('feedback.fields.customer'))->immutable(),
            Field::text('mobile', 15)->label(__('feedback.fields.mobile'))->immutable(),
            Field::text('branch_code', 25)->label('Branch')->immutable(),
            Field::text('location_code', 100)->label('Location')->immutable(),
            Field::choice('call_outcome', array_keys((array) config('crm_feedback.call_outcomes')))->label(__('feedback.fields.call_outcome'))->required()->immutable(),
            Field::choice('rating', array_keys((array) config('crm_feedback.ratings')))->label(__('feedback.fields.rating'))->immutable(),
            Field::integer('nps_score')->label(__('feedback.fields.nps_score'))->rules('max:10')->immutable(),
            Field::choice('nps_category', array_keys((array) config('crm_feedback.nps')))->label(__('feedback.fields.nps_category'))->immutable(),
            Field::choice('satisfaction', array_keys((array) config('crm_feedback.satisfaction')))->label(__('feedback.fields.satisfaction'))->immutable(),
            Field::make('reasons')->label(__('feedback.fields.reasons'))->rules('nullable', 'array')->immutable(),
            Field::text('referral_name', 150)->label(__('feedback.fields.referral_name'))->immutable(),
            Field::text('referral_mobile', 15)->label(__('feedback.fields.referral_mobile'))->immutable(),
            Field::make('referral_email')->label(__('feedback.fields.referral_email'))->rules('nullable', 'email', 'max:150')->immutable(),
            Field::text('referral_model', 150)->label(__('feedback.fields.referral_model'))->immutable(),
            Field::text('remarks', 2000)->label(__('feedback.fields.remarks'))->immutable(),
            Field::flag('concern', false)->label(__('feedback.fields.concern')),
            Field::choice('concern_status', array_keys((array) config('crm_feedback.concern_statuses')))->label(__('feedback.fields.concern_status')),
            Field::text('concern_remarks', 2000)->label(__('feedback.fields.concern_remarks')),
            Field::make('concern_closed_at')->label('Closed at')->rules('nullable', 'date'),
            Field::integer('concern_closed_by', 1)->label('Closed by'),
            Field::integer('user_id', 1)->label('CRE')->required()->immutable(),
            Field::make('answered_at')->label('Called at')->rules('date')->required()->immutable(),
            Field::integer('survey_version', 1)->label('Survey version')->immutable(),
        ];
    }

    /** The survey definition of a code. @return array<string, mixed> */
    public function survey(string $survey): array
    {
        return (array) config('crm_feedback.surveys.'.$survey) ?: throw new \InvalidArgumentException("Unknown survey '{$survey}'.");
    }

    /**
     * Record one call on a record of a survey's work-list.
     *
     * @param  array<string, mixed>  $input  call_outcome, rating, nps_score, satisfaction, reasons[], referral_*, remarks
     *
     * @throws ValidationException when the answers do not follow the survey (field-keyed messages)
     */
    public function record(string $survey, Model $subject, array $input, User $cre): CrmFeedback
    {
        $definition = $this->survey($survey);
        $about = $this->subjects->describe($survey, $subject);
        $outcome = (string) ($input['call_outcome'] ?? '');
        if (! array_key_exists($outcome, (array) config('crm_feedback.call_outcomes'))) {
            $this->fail('call_outcome', __('feedback.messages.call_outcome_required'));
        }

        $row = [
            'survey' => $survey,
            'subject_type' => $about['subject_type'],
            'subject_id' => (int) $subject->getKey(),
            'subject_ref' => $about['ref'],
            'customer_name' => $about['name'] !== '' ? $about['name'] : null,
            'mobile' => $about['mobile'] !== '' ? $about['mobile'] : null,
            'branch_code' => $about['branch_code'],
            'location_code' => $about['location_code'],
            'call_outcome' => $outcome,
            'remarks' => $this->text($input['remarks'] ?? null),
            'user_id' => $cre->id,
            'answered_at' => now()->toDateTimeString(),
            'survey_version' => (int) config('crm_feedback.version', 1),
        ];

        if ($outcome === 'CONNECTED') {
            $row = array_merge($row, match ($definition['flow']) {
                'rating' => $this->ratingAnswers($definition, $input),
                'reasons' => ['reasons' => $this->reasons($definition, $input, $row['remarks'])],
                'delivery' => $this->deliveryAnswers($definition, $input, $row['remarks']),
                default => [],
            });
            if ($this->opensConcern($definition, $row)) {
                $row['concern'] = true;
                $row['concern_status'] = 'OPEN';
            }
        }

        $feedback = $this->create($row);
        if ($feedback->concern) {
            Chat::event($feedback, 'CREATED', __('feedback.events.concern_opened', ['ref' => $feedback->subject_ref]), [], $cre->id);
            app(BusinessNotifier::class)->concern($feedback, true, app(ConcernService::class)->people($feedback));   // DEC-214 S27
        }

        return $feedback;
    }

    /**
     * Whether the answers of a connected call open a concern (DEC-163): the rating (enquiry, test drive), the satisfaction
     * (post delivery) or any selected reason (cancellation) outside the survey's `no_concern` list.
     *
     * @param  array<string, mixed>  $definition
     * @param  array<string, mixed>  $answers
     */
    public function opensConcern(array $definition, array $answers): bool
    {
        if (! ($definition['concern'] ?? false)) {
            return false;
        }
        $fine = (array) ($definition['no_concern'] ?? []);

        return match ($definition['flow'] ?? null) {
            'rating' => ! in_array($answers['rating'] ?? null, $fine, true),
            'delivery' => ! in_array($answers['satisfaction'] ?? null, $fine, true),
            'reasons' => array_diff((array) ($answers['reasons'] ?? []), $fine) !== [],
            default => false,
        };
    }

    /**
     * Close an open concern (DEC-163): `$outcome` CLOSED_SATISFIED or CLOSED_DISSATISFIED, with the closing remark. The
     * closure is an event on the concern's timeline.
     */
    public function closeConcern(CrmFeedback $feedback, string $outcome, ?string $remarks, User $by): CrmFeedback
    {
        if (! $feedback->concern || $feedback->concern_status !== 'OPEN') {
            $this->fail('concern_remarks', __('feedback.messages.concern_not_open'));
        }
        if (! in_array($outcome, ['CLOSED_SATISFIED', 'CLOSED_DISSATISFIED'], true)) {
            $this->fail('concern_status', __('feedback.messages.concern_outcome_required'));
        }
        if ($this->text($remarks) === null) {
            $this->fail('concern_remarks', __('feedback.messages.concern_remarks_required'));
        }

        $feedback = $this->update($feedback, ['concern_status' => $outcome, 'concern_remarks' => $this->text($remarks),
            'concern_closed_at' => now()->toDateTimeString(), 'concern_closed_by' => $by->id]);
        Chat::event($feedback, 'STATUS_CHANGED', __('feedback.events.concern_closed', ['status' => config('crm_feedback.concern_statuses.'.$outcome)]),
            ['remarks' => $feedback->concern_remarks], $by->id);
        app(BusinessNotifier::class)->concern($feedback, false, app(ConcernService::class)->people($feedback));   // DEC-214 S27

        return $feedback;
    }

    /**
     * The feedback status of work-list records: DONE (survey taken), ATTEMPTED (calls without reaching) or PENDING,
     * with the last call.
     *
     * @param  list<int>  $subjectIds
     * @return array<int, array{status: string, last: ?CrmFeedback, calls: int}>
     */
    public function statusFor(string $survey, array $subjectIds): array
    {
        /** @var Collection<int, Collection<int, CrmFeedback>> $calls */
        $calls = CrmFeedback::withoutDataScope()->where('survey', $survey)->whereIn('subject_id', $subjectIds)->orderByDesc('answered_at')->get()
            ->groupBy('subject_id');
        $out = [];
        foreach ($subjectIds as $id) {
            $rows = $calls->get($id, collect());
            $out[$id] = [
                'status' => $rows->contains('call_outcome', 'CONNECTED') ? 'DONE' : ($rows->isNotEmpty() ? 'ATTEMPTED' : 'PENDING'),
                'last' => $rows->first(),
                'calls' => $rows->count(),
            ];
        }

        return $out;
    }

    /** @param array<string, mixed> $definition @param array<string, mixed> $input @return array<string, mixed> */
    private function ratingAnswers(array $definition, array $input): array
    {
        $rating = (string) ($input['rating'] ?? '');
        if (! array_key_exists($rating, (array) config('crm_feedback.ratings'))) {
            $this->fail('rating', __('feedback.messages.rating_required'));
        }
        $reasons = in_array($rating, ['POOR', 'UNACCEPTABLE'], true) ? $this->reasons($definition, $input, $this->text($input['remarks'] ?? null)) : null;

        return ['rating' => $rating, 'reasons' => $reasons];
    }

    /** @param array<string, mixed> $definition @param array<string, mixed> $input @return array<string, mixed> */
    private function deliveryAnswers(array $definition, array $input, ?string $remarks): array
    {
        $score = $input['nps_score'] ?? null;
        if (! is_numeric($score) || (int) $score < 0 || (int) $score > 10 || (string) (int) $score !== (string) $score) {
            $this->fail('nps_score', __('feedback.messages.nps_required'));
        }
        $score = (int) $score;
        $category = collect((array) config('crm_feedback.nps'))->search(fn (array $band) => $score >= $band[0] && $score <= $band[1]);
        $satisfaction = (string) ($input['satisfaction'] ?? '');
        if (! array_key_exists($satisfaction, (array) config('crm_feedback.satisfaction'))) {
            $this->fail('satisfaction', __('feedback.messages.satisfaction_required'));
        }
        $answers = ['nps_score' => $score, 'nps_category' => $category ?: null, 'satisfaction' => $satisfaction];

        if (in_array($satisfaction, ['VERY_SATISFIED', 'SATISFIED'], true)) {
            $referral = array_map(fn ($v) => $this->text($v), [
                'referral_name' => $input['referral_name'] ?? null, 'referral_mobile' => $input['referral_mobile'] ?? null,
                'referral_email' => $input['referral_email'] ?? null, 'referral_model' => $input['referral_model'] ?? null,
            ]);
            if (array_filter($referral) !== []) {
                if ($referral['referral_name'] === null) {
                    $this->fail('referral_name', __('feedback.messages.referral_name_required'));
                }
                $mobile = substr((string) preg_replace('/\D/', '', (string) $referral['referral_mobile']), -10);
                if (strlen($mobile) !== 10) {
                    $this->fail('referral_mobile', __('feedback.messages.referral_mobile'));
                }
                $referral['referral_mobile'] = $mobile;
            }
            $answers += $referral;
        } elseif (in_array($satisfaction, ['DISSATISFIED', 'VERY_DISSATISFIED'], true)) {
            $answers['reasons'] = $this->reasons($definition, $input, $remarks);
        }

        return $answers;
    }

    /**
     * The chosen reasons (at least one, known codes); "Other" needs remarks.
     *
     * @param  array<string, mixed>  $definition
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function reasons(array $definition, array $input, ?string $remarks): array
    {
        $chosen = array_values(array_unique(array_map('strval', (array) ($input['reasons'] ?? []))));
        $known = array_keys((array) ($definition['reasons'] ?? []));
        if ($chosen === [] || array_diff($chosen, $known) !== []) {
            $this->fail('reasons', __('feedback.messages.reasons_required'));
        }
        if (in_array('OTHER', $chosen, true) && $remarks === null) {
            $this->fail('remarks', __('feedback.messages.other_needs_remarks'));
        }

        return $chosen;
    }

    private function text(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
