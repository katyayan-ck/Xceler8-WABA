<?php

namespace Tests\Feature\Sales;

use App\Models\CRM\CrmFeedback;
use App\Models\Module\Booking\BookingDelivery;
use App\Models\User;
use App\Services\Sales\Feedback\CrmFeedbackService;
use App\Services\Sales\Feedback\FeedbackSubjects;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\MakesSalesRecords;
use Tests\TestCase;

/**
 * DEC-148 / DEC-163: the CRM feedback surveys follow the owner's branching (rating, cancellation reasons, post-delivery
 * NPS / satisfaction / referral) and the concern rule (anything but the listed answers opens a concern), a call that does not reach the customer is an attempt, the work-lists move a record
 * to Done once surveyed, walk-in enquiries are left out, and the screens follow the permissions.
 */
class CrmFeedbackTest extends TestCase
{
    use DatabaseTransactions, MakesSalesRecords;

    private User $cre;

    private CrmFeedbackService $feedback;

    private FeedbackSubjects $subjects;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cre = User::role('superadmin')->firstOrFail();
        $this->actingAs($this->cre, 'backpack');
        $this->feedback = app(CrmFeedbackService::class);
        $this->subjects = app(FeedbackSubjects::class);
    }

    private function subject(string $survey): Model
    {
        // DEC-220: a subject of its own on the survey's pending list
        $id = match ($survey) {
            'ENQUIRY' => $this->anEnquiry(['name' => 'Feedback Customer'])->id,
            'BOOKING_CANCELLATION' => $this->aBooking(['status' => 3, 'enq_no' => 'XENQ-'.$this->anEnquiry(['name' => 'Cancelled Customer'])->id])->id,
            'POST_DELIVERY' => (function (): int {
                $booking = $this->aBooking(['status' => 2, 'enq_no' => 'XENQ-'.$this->anEnquiry(['name' => 'Delivered Customer'])->id]);
                BookingDelivery::create(['bid' => $booking->id, 'remarks' => '', 'status' => 1]);

                return $booking->id;
            })(),
        };

        return $this->subjects->query($survey, 'PENDING')->whereKey($id)->firstOrFail();
    }

    /** @param array<string, mixed> $input */
    private function refusedOn(string $survey, Model $subject, array $input, string $field): void
    {
        try {
            $this->feedback->record($survey, $subject, $input, $this->cre);
            $this->fail("Expected a refusal on {$field}.");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    public function test_the_enquiry_survey_follows_the_rating_and_opens_a_pre_sales_concern(): void
    {
        $enquiry = $this->subject('ENQUIRY');

        $this->refusedOn('ENQUIRY', $enquiry, ['call_outcome' => 'CONNECTED'], 'rating');
        $this->refusedOn('ENQUIRY', $enquiry, ['call_outcome' => 'CONNECTED', 'rating' => 'POOR'], 'reasons');
        $this->refusedOn('ENQUIRY', $enquiry, ['call_outcome' => 'CONNECTED', 'rating' => 'POOR', 'reasons' => ['OTHER']], 'remarks');
        $this->refusedOn('ENQUIRY', $enquiry, ['call_outcome' => 'CONNECTED', 'rating' => 'POOR', 'reasons' => ['NOT_A_REASON']], 'reasons');

        $attempt = $this->feedback->record('ENQUIRY', $enquiry, ['call_outcome' => 'NOT_REACHABLE', 'remarks' => 'switched off'], $this->cre);
        $this->assertFalse($attempt->concern);
        $this->assertSame('ATTEMPTED', $this->feedback->statusFor('ENQUIRY', [(int) $enquiry->getKey()])[(int) $enquiry->getKey()]['status']);

        $row = $this->feedback->record('ENQUIRY', $enquiry, ['call_outcome' => 'CONNECTED', 'rating' => 'UNACCEPTABLE',
            'reasons' => ['NO_RESPONSE', 'OTHER'], 'remarks' => 'Nobody called back'], $this->cre);
        $this->assertSame(['NO_RESPONSE', 'OTHER'], $row->reasons);
        $this->assertTrue($row->concern);
        $this->assertSame('OPEN', $row->concern_status);
        $this->assertSame('DONE', $this->feedback->statusFor('ENQUIRY', [(int) $enquiry->getKey()])[(int) $enquiry->getKey()]['status']);
        $this->assertFalse($this->subjects->query('ENQUIRY', 'PENDING')->whereKey($enquiry->getKey())->exists(), 'it leaves the Pending list');

        $this->refusedOnClose($row, 'CLOSED_SATISFIED', '', 'concern_remarks');
        $this->refusedOnClose($row, 'CLOSED', 'Called by the sales manager', 'concern_status');
        $closed = $this->feedback->closeConcern($row, 'CLOSED_SATISFIED', 'Called by the sales manager', $this->cre);
        $this->assertSame('CLOSED_SATISFIED', $closed->concern_status);
        $this->refusedOnClose($closed, 'CLOSED_DISSATISFIED', 'Again', 'concern_remarks');
    }

    public function test_an_excellent_or_good_rating_needs_no_reasons_and_opens_no_concern_only_when_excellent(): void
    {
        $enquiry = $this->subject('ENQUIRY');
        $excellent = $this->feedback->record('ENQUIRY', $enquiry, ['call_outcome' => 'CONNECTED', 'rating' => 'EXCELLENT'], $this->cre);
        $this->assertFalse($excellent->concern);
        $this->assertNull($excellent->reasons);

        $good = $this->feedback->record('ENQUIRY', $enquiry, ['call_outcome' => 'CONNECTED', 'rating' => 'GOOD', 'reasons' => ['NO_RESPONSE'], 'remarks' => 'Fine'], $this->cre);
        $this->assertNull($good->reasons, 'reasons are only kept for Poor / Unacceptable');
        $this->assertTrue($good->concern, 'anything but Excellent is a pre-sales concern');
    }

    public function test_the_cancellation_survey_needs_a_reason(): void
    {
        $booking = $this->subject('BOOKING_CANCELLATION');

        $this->refusedOn('BOOKING_CANCELLATION', $booking, ['call_outcome' => 'CONNECTED'], 'reasons');
        $row = $this->feedback->record('BOOKING_CANCELLATION', $booking, ['call_outcome' => 'CONNECTED', 'reasons' => ['POSTPONED']], $this->cre);
        $this->assertSame(['POSTPONED'], $row->reasons);
        $this->assertFalse($row->concern);
        $this->assertSame('BOOKING', $row->subject_type);
    }

    /** DEC-163 (owner 15-10): every answer opens a concern except three cancellation reasons. */
    public function test_a_cancellation_opens_a_concern_unless_every_reason_is_one_of_the_three(): void
    {
        $booking = $this->subject('BOOKING_CANCELLATION');
        $record = fn (array $reasons) => $this->feedback->record('BOOKING_CANCELLATION', $booking,
            ['call_outcome' => 'CONNECTED', 'reasons' => $reasons], $this->cre);

        $this->assertFalse($record(['NOT_INTERESTED', 'POSTPONED', 'OTHER_BRAND'])->concern);
        $this->assertTrue($record(['POSTPONED', 'NOT_GOOD_DEAL'])->concern, 'one reason outside the three is enough');
        $this->assertTrue($record(['DID_NOT_CANCEL'])->concern);
        $this->assertSame('OPEN', $record(['FINANCE_DIFFICULTY'])->concern_status);
    }

    public function test_the_post_delivery_survey_scores_nps_and_branches_on_satisfaction(): void
    {
        $booking = $this->subject('POST_DELIVERY');

        $this->refusedOn('POST_DELIVERY', $booking, ['call_outcome' => 'CONNECTED', 'nps_score' => 11, 'satisfaction' => 'SATISFIED'], 'nps_score');
        $this->refusedOn('POST_DELIVERY', $booking, ['call_outcome' => 'CONNECTED', 'nps_score' => 9], 'satisfaction');
        $this->refusedOn('POST_DELIVERY', $booking, ['call_outcome' => 'CONNECTED', 'nps_score' => 3, 'satisfaction' => 'DISSATISFIED'], 'reasons');
        $this->refusedOn('POST_DELIVERY', $booking, ['call_outcome' => 'CONNECTED', 'nps_score' => 10, 'satisfaction' => 'SATISFIED', 'referral_mobile' => '98'], 'referral_name');

        $promoter = $this->feedback->record('POST_DELIVERY', $booking, ['call_outcome' => 'CONNECTED', 'nps_score' => '10', 'satisfaction' => 'VERY_SATISFIED',
            'referral_name' => 'Ravi', 'referral_mobile' => '+91 98290 12345', 'referral_model' => 'XUV 3XO'], $this->cre);
        $this->assertSame('PROMOTER', $promoter->nps_category);
        $this->assertSame('9829012345', $promoter->referral_mobile);
        $this->assertFalse($promoter->concern);
        $somewhat = $this->feedback->record('POST_DELIVERY', $booking, ['call_outcome' => 'CONNECTED', 'nps_score' => 8, 'satisfaction' => 'SOMEWHAT_SATISFIED'], $this->cre);
        $this->assertTrue($somewhat->concern, 'DEC-163: anything below Satisfied opens a concern');

        $detractor = $this->feedback->record('POST_DELIVERY', $booking, ['call_outcome' => 'CONNECTED', 'nps_score' => 4, 'satisfaction' => 'VERY_DISSATISFIED',
            'reasons' => ['DOCUMENTATION']], $this->cre);
        $this->assertSame('DETRACTOR', $detractor->nps_category);
        $this->assertSame(['DOCUMENTATION'], $detractor->reasons);
        $this->assertNull($detractor->referral_name);
        $this->assertTrue($detractor->concern);
    }

    public function test_walk_in_enquiries_are_not_on_the_enquiry_survey(): void
    {
        $walkIn = $this->anEnquiry(['enquiry_type' => 'WALK_IN'])->id;

        $this->assertFalse($this->subjects->query('ENQUIRY', 'ALL')->whereKey($walkIn)->exists());
    }

    public function test_the_feedback_screens_follow_access(): void
    {
        foreach (array_keys(FeedbackSubjects::SLUGS) as $slug) {
            $this->get(route('sales.feedback.index', $slug))->assertOk()->assertSee('Feedback');
        }
        $enquiry = $this->subject('ENQUIRY');
        $this->get(route('sales.feedback.create', ['enquiry', $enquiry->getKey()]))->assertOk()
            ->assertSee('please rate us on your overall experience at Bikaner Motors')->assertSee('अति उत्तम');
        $this->post(route('sales.feedback.store', ['enquiry', $enquiry->getKey()]), ['call_outcome' => 'CONNECTED', 'rating' => 'POOR', 'reasons' => ['STAFF_BEHAVIOUR']])
            ->assertRedirect(route('sales.feedback.index', 'enquiry'));
        $this->assertSame(1, CrmFeedback::query()->where('survey', 'ENQUIRY')->where('subject_id', $enquiry->getKey())->count());
        $this->get(route('sales.feedback.concerns'))->assertRedirect();   // DEC-163: moved to Concerns → Internal
        $this->get(route('sales.concerns.index', 'enquiry'))->assertOk()->assertSee('Staff behaviour was unsatisfactory');

        $viewer = User::create(['username' => 'zq_fdbk_'.uniqid(), 'password' => bcrypt('password'), 'user_type' => 'Emp', 'is_active' => 1]);
        $viewer->givePermissionTo('sls.fdbk.vw');
        $this->flushSession();
        $this->actingAs($viewer, 'backpack');
        $this->get(route('sales.feedback.index', 'enquiry'))->assertOk();
        $this->get(route('sales.feedback.create', ['enquiry', $enquiry->getKey()]))->assertForbidden();
        $this->get(route('sales.feedback.index', 'not-a-survey'))->assertNotFound();
    }

    private function refusedOnClose(CrmFeedback $row, string $outcome, string $remarks, string $field): void
    {
        try {
            $this->feedback->closeConcern($row, $outcome, $remarks, $this->cre);
            $this->fail('Expected a refusal.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }
}
