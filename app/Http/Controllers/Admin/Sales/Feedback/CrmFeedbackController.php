<?php

namespace App\Http\Controllers\Admin\Sales\Feedback;

use App\Http\Controllers\Controller;
use App\Models\CRM\CrmFeedback;
use App\Services\Sales\Feedback\CrmFeedbackService;
use App\Services\Sales\Feedback\FeedbackSubjects;
use App\Support\Ui\RowAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Sales → CRM Sales → Feedback (DEC-148): the four survey work-lists (new enquiry, new test drive, cancelled booking,
 * new vehicle delivery) and the survey page; the concerns are ConcernController (DEC-163). Thin: FeedbackSubjects picks the records,
 * CrmFeedbackService saves and checks the answers; the questions are in config/crm_feedback.php.
 */
class CrmFeedbackController extends Controller
{
    /** Inject the services. */
    public function __construct(private readonly FeedbackSubjects $subjects, private readonly CrmFeedbackService $feedback) {}

    /** A survey's work-list: status filter (Pending / Done / All), search, 50 per page. */
    public function index(Request $request, string $survey): View
    {
        if (! backpack_user()->can('sls.fdbk.vw')) {
            abort(403, 'Unauthorized. You do not have permission to perform this action.');
        }
        $code = $this->code($survey);
        $status = in_array($request->query('status'), ['PENDING', 'DONE', 'ALL'], true) ? (string) $request->query('status') : 'PENDING';
        $search = trim((string) $request->query('q', ''));
        $page = $this->subjects->query($code, $status, $search)->paginate(50)->withQueryString();
        $states = $this->feedback->statusFor($code, array_map(fn ($m) => (int) $m->getKey(), $page->items()));
        $canTake = backpack_user()->can('sls.fdbk.cr');

        $rows = collect($page->items())->map(function ($subject) use ($code, $states, $canTake, $survey) {
            $about = $this->subjects->describe($code, $subject);
            $state = $states[(int) $subject->getKey()];

            return $about + [
                'id' => (int) $subject->getKey(),
                'status' => $state['status'],
                'calls' => $state['calls'],
                'last' => $state['last'],
                'action' => $canTake ? RowAction::group(RowAction::link('feedback', route('sales.feedback.create', [$survey, $subject->getKey()]))) : '',
            ];
        });

        return view('admin.sales.feedback.list', [
            'title' => $this->feedback->survey($code)['title'],
            'survey' => $survey,
            'code' => $code,
            'rows' => $rows,
            'page' => $page,
            'status' => $status,
            'search' => $search,
        ]);
    }

    /** The survey page for one record. */
    public function create(string $survey, int $id): View
    {
        if (! backpack_user()->can('sls.fdbk.cr')) {
            abort(403, 'Unauthorized. You do not have permission to perform this action.');
        }
        $code = $this->code($survey);
        $subject = $this->subjects->find($code, $id);

        return view('admin.sales.feedback.form', [
            'title' => __('feedback.titles.take'),
            'survey' => $survey,
            'code' => $code,
            'definition' => $this->feedback->survey($code),
            'about' => $this->subjects->describe($code, $subject),
            'subjectId' => $id,
            'history' => CrmFeedback::query()->with('user')->where('survey', $code)->where('subject_id', $id)->orderByDesc('answered_at')->get(),
        ]);
    }

    /** Save the call / survey. */
    public function store(Request $request, string $survey, int $id): RedirectResponse
    {
        if (! backpack_user()->can('sls.fdbk.cr')) {
            abort(403, 'Unauthorized. You do not have permission to perform this action.');
        }
        $code = $this->code($survey);
        $subject = $this->subjects->find($code, $id);
        $row = $this->feedback->record($code, $subject, $request->only(['call_outcome', 'rating', 'nps_score', 'satisfaction', 'reasons',
            'referral_name', 'referral_mobile', 'referral_email', 'referral_model', 'remarks']), backpack_user());

        \Alert::success($row->call_outcome === 'CONNECTED'
            ? __('feedback.flash.saved', ['ref' => $row->subject_ref])
            : __('feedback.flash.attempt_saved', ['ref' => $row->subject_ref, 'outcome' => config('crm_feedback.call_outcomes.'.$row->call_outcome)]))->flash();

        return redirect()->route('sales.feedback.index', $survey);
    }

    private function code(string $survey): string
    {
        abort_unless(array_key_exists($survey, FeedbackSubjects::SLUGS), 404);

        return FeedbackSubjects::survey($survey);
    }
}
