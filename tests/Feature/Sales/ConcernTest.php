<?php

namespace Tests\Feature\Sales;

use App\Models\CRM\CrmFeedback;
use App\Models\CRM\Enquiry;
use App\Models\User;
use App\Services\Sales\Feedback\ConcernService;
use App\Services\Sales\Feedback\CrmFeedbackService;
use App\Services\Sales\Feedback\FeedbackSubjects;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\MakesSalesRecords;
use Tests\TestCase;

/**
 * DEC-163: internal concerns from CRM feedback calls — the stage lists put the oldest open concern first and filter by
 * closure, the concern page shows the answers and the consultant with the upline, remarks and closing need
 * `sls.cncn.ed`, and viewing needs `sls.cncn.vw`.
 */
class ConcernTest extends TestCase
{
    use DatabaseTransactions, MakesSalesRecords;

    private User $cre;

    private CrmFeedbackService $feedback;

    private ConcernService $concerns;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cre = User::role('superadmin')->firstOrFail();
        $this->actingAs($this->cre, 'backpack');
        $this->feedback = app(CrmFeedbackService::class);
        $this->concerns = app(ConcernService::class);
    }

    private function enquiry(): Model
    {
        return app(FeedbackSubjects::class)->query('ENQUIRY', 'PENDING')->whereKey($this->anEnquiry(['name' => 'Concern Customer'])->id)->firstOrFail();
    }

    private function concern(Model $enquiry, string $calledAt): CrmFeedback
    {
        $row = $this->feedback->record('ENQUIRY', $enquiry, ['call_outcome' => 'CONNECTED', 'rating' => 'FAIR', 'remarks' => 'Slow reply'], $this->cre);
        $row->forceFill(['answered_at' => $calledAt])->saveQuietly();

        return $row;
    }

    public function test_the_list_shows_the_oldest_open_concern_first_and_filters_by_closure(): void
    {
        $enquiry = $this->enquiry();
        $newer = $this->concern($enquiry, '2026-10-10 10:00:00');
        $older = $this->concern($enquiry, '2001-01-01 10:00:00');
        $closed = $this->concern($enquiry, '2000-06-01 10:00:00');
        $this->feedback->closeConcern($closed, 'CLOSED_DISSATISFIED', 'Customer still unhappy', $this->cre);

        $open = collect($this->concerns->list('ENQUIRY', 'OPEN')->items())->pluck('id');
        $this->assertSame($older->id, $open->first(), 'oldest open concern on top');
        $this->assertTrue($open->search($older->id) < $open->search($newer->id));
        $this->assertFalse($open->contains($closed->id));
        $this->assertTrue(collect($this->concerns->list('ENQUIRY', 'CLOSED_DISSATISFIED')->items())->pluck('id')->contains($closed->id));
        $this->assertFalse(collect($this->concerns->list('ENQUIRY', 'CLOSED_SATISFIED')->items())->pluck('id')->contains($closed->id));
    }

    public function test_the_page_shows_the_answers_and_the_consultant_and_closes_with_an_outcome(): void
    {
        $enquiry = $this->enquiry();
        $concern = $this->concern($enquiry, now()->subDays(3)->toDateTimeString());

        $answers = $this->concerns->answers($concern);
        $this->assertSame('Fair', $answers[0]['answer']);
        $this->assertSame('Slow reply', end($answers)['answer']);

        $consultant = Enquiry::withoutDataScope()->whereKey($enquiry->getKey())->value('x8_sc_code');
        $people = $this->concerns->people($concern);
        if ($consultant && User::query()->where('username', $consultant)->exists()) {
            $this->assertSame($consultant, $people['consultant']['username']);
        } else {
            $this->assertNull($people['consultant']);
        }

        $this->get(route('sales.concerns.show', $concern->id))->assertOk()->assertSee('Slow reply')->assertSee('Close concern');
        $this->post(route('sales.concerns.close', $concern->id), ['concern_status' => 'CLOSED_SATISFIED', 'concern_remarks' => 'Manager called, sorted'])
            ->assertRedirect(route('sales.concerns.show', $concern->id));
        $this->assertSame('CLOSED_SATISFIED', $concern->fresh()->concern_status);
        $this->get(route('sales.concerns.index', 'enquiry').'?status=CLOSED_SATISFIED')->assertOk()->assertSee($concern->subject_ref);
    }

    public function test_remarks_and_closing_need_the_edit_permission(): void
    {
        $concern = $this->concern($this->enquiry(), now()->toDateTimeString());
        $this->assertTrue($this->concerns->remark($concern, 'Customer not reachable', null, $this->cre)->ok);

        $viewer = User::create(['username' => 'zq_cncn_'.uniqid(), 'password' => bcrypt('password'), 'user_type' => 'Emp', 'is_active' => 1]);
        $viewer->givePermissionTo('sls.cncn.vw');
        $this->assertFalse($this->concerns->remark($concern, 'Not allowed', null, $viewer)->ok);
        $this->assertFalse($this->concerns->remark($concern, '  ', null, $this->cre)->ok, 'an empty remark is refused');

        $this->flushSession();
        $this->actingAs($viewer, 'backpack');
        $this->get(route('sales.concerns.index', 'enquiry'))->assertOk();
        $this->get(route('sales.concerns.show', $concern->id))->assertOk()->assertDontSee('Close concern');
        $this->post(route('sales.concerns.close', $concern->id), ['concern_status' => 'CLOSED_SATISFIED', 'concern_remarks' => 'x'])->assertForbidden();
        $this->get(route('sales.concerns.index', 'not-a-stage'))->assertNotFound();

        $stranger = User::create(['username' => 'zq_none_'.uniqid(), 'password' => bcrypt('password'), 'user_type' => 'Emp', 'is_active' => 1]);
        $this->flushSession();
        $this->actingAs($stranger, 'backpack');
        $this->get(route('sales.concerns.index', 'enquiry'))->assertForbidden();
    }
}
