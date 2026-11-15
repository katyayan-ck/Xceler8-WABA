<?php

namespace App\Http\Controllers\Admin\Sales\Enquiry;

use App\Http\Controllers\Controller;
use App\Services\Sales\Enquiry\Demo\DemoEnquiryListService;
use App\Services\Sales\Enquiry\EnquiryAudienceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Sales → Enquiry list screens of the WABA edition: WhatsApp Campaign Enquiries, Unassigned Quick Enquiries and
 * Unassigned Long Enquiries — the main app's design and flow on demo data (DemoEnquiryListService), plus a read-only
 * view page per row. Open for sls.enqr.vw, sls.wcmp.mg or sls.wcmp.broadcast (EnquiryAudienceService::canOpenPage()).
 */
class DemoEnquiryListController extends Controller
{
    /** Inject the demo list service and the audience service (page access). */
    public function __construct(
        private readonly DemoEnquiryListService $lists,
        private readonly EnquiryAudienceService $audience,
    ) {}

    /** WhatsApp Campaign Enquiries. */
    public function whatsappCampaign(): View
    {
        return $this->grid(DemoEnquiryListService::WHATSAPP);
    }

    /** Unassigned Quick Enquiries. */
    public function unassignedQuick(): View
    {
        return $this->grid(DemoEnquiryListService::UNASSIGNED_QUICK);
    }

    /** Unassigned Long Enquiries. */
    public function unassignedLong(): View
    {
        return $this->grid(DemoEnquiryListService::UNASSIGNED_LONG);
    }

    /** Grid rows: `{rows, lastRow}` for list_type, startRow, endRow (none = all, for exports), searchText, sortModel, filterModel. */
    public function data(Request $request): JsonResponse
    {
        $this->authorizeView();
        $listType = (string) $request->input('list_type', DemoEnquiryListService::WHATSAPP);
        abort_unless($this->lists->isList($listType), 404);

        return response()->json($this->lists->page($listType, $request->only(['startRow', 'endRow', 'searchText', 'sortModel', 'filterModel'])));
    }

    /** The read-only view page of one row (`demo-900001`, or `live-{id}` for a pushed WhatsApp enquiry). */
    public function view(string $key): View
    {
        $this->authorizeView();
        $row = $this->lists->find($key) ?? abort(404);
        [$listTitle, $listRoute] = DemoEnquiryListService::LISTS[$row['list_type']];

        return view('admin.sales.enquiry.demo.view', [
            'title' => 'View Enquiry : '.$row['x8_enquiry_no'],
            'row' => $row,
            'sections' => $this->lists->sections($row),
            'listTitle' => $listTitle,
            'listUrl' => route($listRoute),
        ]);
    }

    private function grid(string $listType): View
    {
        $this->authorizeView();

        return view('admin.sales.enquiry.demo.grid', [
            'title' => DemoEnquiryListService::LISTS[$listType][0],
            'gridConfig' => [
                'list_type' => $listType,
                'columns' => $this->lists->columns($listType),
                'defaultColumns' => $this->lists->defaultColumns($listType),
            ],
        ]);
    }

    /** Enquiry viewers, campaign managers and blasters. */
    private function authorizeView(): void
    {
        if (! $this->audience->canOpenPage(backpack_user())) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }
    }
}
