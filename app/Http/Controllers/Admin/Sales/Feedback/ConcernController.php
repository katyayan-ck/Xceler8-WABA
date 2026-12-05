<?php

namespace App\Http\Controllers\Admin\Sales\Feedback;

use App\Http\Controllers\Controller;
use App\Models\CRM\CrmFeedback;
use App\Services\Sales\Feedback\ConcernService;
use App\Services\Sales\Feedback\CrmFeedbackService;
use App\Services\Sales\Feedback\FeedbackSubjects;
use App\Support\Ui\RowAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Sales → CRM Sales → Concerns → Internal (DEC-163): the concerns raised by feedback calls, one list per stage (open
 * ones oldest first), and the concern page (answers, consultant and upline, remarks / documents / calls on the
 * platform timeline, closure). Thin: ConcernService reads, CrmFeedbackService closes.
 */
class ConcernController extends Controller
{
    /** Inject the services. */
    public function __construct(private readonly ConcernService $concerns, private readonly CrmFeedbackService $feedback) {}

    /** One stage's concerns: filter Open (default) / Closed with Satisfaction / Closed with Dissatisfaction / All. */
    public function index(Request $request, string $stage): View
    {
        if (! backpack_user()->can('sls.cncn.vw')) {
            abort(403, 'Unauthorized. You do not have permission to perform this action.');
        }
        $survey = $this->survey($stage);
        $status = in_array($request->query('status'), ConcernService::FILTERS, true) ? (string) $request->query('status') : 'OPEN';
        $search = trim((string) $request->query('q', ''));
        $page = $this->concerns->list($survey, $status, $search);

        return view('admin.sales.concerns.list', [
            'title' => __('feedback.titles.concerns_stage', ['stage' => __('feedback.stages.'.$stage)]),
            'stage' => $stage,
            'survey' => $survey,
            'page' => $page,
            'rows' => collect($page->items())->map(fn (CrmFeedback $c) => [
                'concern' => $c,
                'age' => $this->concerns->ageDays($c),
                'action' => RowAction::group(RowAction::link('view', route('sales.concerns.show', $c->id))),
            ]),
            'status' => $status,
            'search' => $search,
            'counts' => $this->concerns->openCounts(),
        ]);
    }

    /** The concern page. */
    public function show(int $id): View
    {
        if (! backpack_user()->can('sls.cncn.vw')) {
            abort(403, 'Unauthorized. You do not have permission to perform this action.');
        }
        $concern = CrmFeedback::query()->with('user')->where('concern', true)->findOrFail($id);

        return view('admin.sales.concerns.show', [
            'title' => __('feedback.titles.concern').' — '.$concern->subject_ref,
            'concern' => $concern,
            'stage' => FeedbackSubjects::slug($concern->survey),
            'definition' => $this->feedback->survey($concern->survey),
            'answers' => $this->concerns->answers($concern),
            'people' => $this->concerns->people($concern),
            'age' => $this->concerns->ageDays($concern),
            'canEdit' => backpack_user()->can('sls.cncn.ed'),
        ]);
    }

    /** Close the concern with Satisfaction or Dissatisfaction and the closing remark. */
    public function close(Request $request, int $id): RedirectResponse
    {
        if (! backpack_user()->can('sls.cncn.ed')) {
            abort(403, 'Unauthorized. You do not have permission to perform this action.');
        }
        $concern = $this->feedback->closeConcern(CrmFeedback::query()->where('concern', true)->findOrFail($id),
            (string) $request->input('concern_status'), $request->input('concern_remarks'), backpack_user());
        \Alert::success(__('feedback.flash.concern_closed', ['ref' => $concern->subject_ref]))->flash();

        return redirect()->route('sales.concerns.show', $concern->id);
    }

    private function survey(string $stage): string
    {
        abort_unless(array_key_exists($stage, FeedbackSubjects::SLUGS), 404);

        return FeedbackSubjects::survey($stage);
    }
}
