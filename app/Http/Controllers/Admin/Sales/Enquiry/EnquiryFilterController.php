<?php

namespace App\Http\Controllers\Admin\Sales\Enquiry;

use App\Http\Controllers\Controller;
use App\Models\CRM\EnquiryFilter;
use App\Services\Sales\Enquiry\EnquiryAudienceService;
use App\Services\Sales\Enquiry\EnquiryFilterService;
use App\Support\ErrorRef;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Enquiry Filter page (DEC-123): the one enquiry list of the lite edition (owner 09-10: every type and stage), filtered
 * inside the viewer's data scope, plus the shared saved filters — the WhatsApp campaign audiences.
 * Opens for `sls.enqr.vw`, `sls.wcmp.mg` or `sls.wcmp.broadcast`; only `sls.wcmp.mg` creates, edits and deletes saved
 * filters.
 */
class EnquiryFilterController extends Controller
{
    /** Inject the audience (query) and saved-filter (write) services. */
    public function __construct(
        private readonly EnquiryAudienceService $audience,
        private readonly EnquiryFilterService $filters,
    ) {}

    /** The filter page (needs `sls.enqr.vw`, `sls.wcmp.mg` or `sls.wcmp.broadcast`). */
    public function index(): View
    {
        $this->authorizeView();

        return view('admin.sales.enquiry.filter', [
            'title' => 'Enquiry Filter',
            'definitions' => $this->audience->filters(),
            'facets' => $this->audience->facets([]),   // cascading choices + count, in the viewer's scope
            'saved' => $this->audience->saved(),
            'canManage' => backpack_user()->can(EnquiryAudienceService::MANAGE),
        ]);
    }

    /**
     * The live count and the cascading choices for the posted filters: `{count, options: {key: [{value, label, count}]}}`
     * (same access as the page). Called on every filter change (owner 09-10: real-time, cascading).
     */
    public function facets(Request $request): JsonResponse
    {
        $this->authorizeView();

        return response()->json($this->audience->facets($this->audience->normalise((array) $request->input('filters', []))));
    }

    /** Grid rows for the posted filters: `{rows, total}` (same access as the page). */
    public function data(Request $request): JsonResponse
    {
        $this->authorizeView();
        $filters = $this->audience->normalise((array) $request->input('filters', []));
        $offset = max(0, (int) $request->input('offset', 0));
        $limit = min(500, max(1, (int) $request->input('limit', 100)));

        return response()->json([
            'rows' => $this->audience->rows($filters, $limit, $offset),
            'total' => $this->audience->count($filters),
        ]);
    }

    /** Save the posted filters under a new name (needs `sls.wcmp.mg`). */
    public function store(Request $request): JsonResponse
    {
        if (! backpack_user()->can('sls.wcmp.mg')) {
            abort(403, 'Unauthorized. You do not have permission to manage campaigns.');
        }

        return $this->save($request, null);
    }

    /** Replace a saved filter's name and values (needs `sls.wcmp.mg`). */
    public function update(Request $request, int $id): JsonResponse
    {
        if (! backpack_user()->can('sls.wcmp.mg')) {
            abort(403, 'Unauthorized. You do not have permission to manage campaigns.');
        }

        return $this->save($request, EnquiryFilter::query()->findOrFail($id));
    }

    /** Delete a saved filter (needs `sls.wcmp.mg`). */
    public function destroy(int $id): JsonResponse
    {
        if (! backpack_user()->can('sls.wcmp.mg')) {
            abort(403, 'Unauthorized. You do not have permission to manage campaigns.');
        }
        app(EnquiryFilterService::class)->delete(EnquiryFilter::query()->findOrFail($id));   // DEC-177

        return response()->json(['message' => __('sales.flash.enquiry_filter_deleted'), 'saved' => $this->audience->saved()]);
    }

    /** Create (no model) or update a saved filter through its entity service. */
    private function save(Request $request, ?EnquiryFilter $existing): JsonResponse
    {
        $filters = $this->audience->normalise((array) $request->input('filters', []));
        if ($filters === []) {
            return response()->json(['message' => __('sales.flash.enquiry_filter_empty')], 422);
        }
        $input = ['name' => (string) $request->input('name', $existing?->getAttribute('name') ?? ''), 'filters' => $filters, 'is_active' => true];
        try {
            $saved = $existing ? $this->filters->update($existing, $input) : $this->filters->create($input);
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        } catch (\Throwable $e) {
            return response()->json(['message' => ErrorRef::userMessage($e)], 500);
        }

        return response()->json([
            'message' => __('sales.flash.enquiry_filter_saved', ['name' => $saved->getAttribute('name')]),
            'id' => $saved->getKey(),
            'saved' => $this->audience->saved(),
        ]);
    }

    /** Enquiry viewers, campaign managers and blasters (owner 09-10). */
    private function authorizeView(): void
    {
        if (! $this->audience->canOpenPage(backpack_user())) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }
    }
}
