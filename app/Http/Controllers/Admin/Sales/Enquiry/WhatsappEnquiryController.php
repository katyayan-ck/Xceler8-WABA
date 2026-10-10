<?php

namespace App\Http\Controllers\Admin\Sales\Enquiry;

use App\Http\Controllers\Controller;
use App\Services\Sales\Enquiry\EnquiryAudienceService;
use App\Services\Sales\Enquiry\WhatsappEnquiryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "WhatsApp Campaign Enquiries" listing (owner 10-10, DEC-128, lite): the WhatsApp campaign enquiries as a plain
 * paginated grid (the dev/admin columns, no actions, no export), inside the viewer's data scope. These enquiries change
 * only through WhatsappEnquiryService (no screens). Opens for sls.enqr.vw, sls.wcmp.mg or sls.wcmp.broadcast.
 */
class WhatsappEnquiryController extends Controller
{
    /** Inject the WhatsApp enquiry service (rows) and the audience service (page access). */
    public function __construct(
        private readonly WhatsappEnquiryService $enquiries,
        private readonly EnquiryAudienceService $audience,
    ) {}

    /** The listing page. */
    public function index(): View
    {
        $this->authorizeView();

        return view('admin.sales.enquiry.whatsapp-campaign', ['title' => 'WhatsApp Campaign Enquiries']);
    }

    /** One page of rows: `{rows, total}` (`offset`, `limit` ≤ 500). */
    public function data(Request $request): JsonResponse
    {
        $this->authorizeView();

        return response()->json($this->enquiries->whatsappList((int) $request->input('offset', 0), (int) $request->input('limit', 50)));
    }

    /** Enquiry viewers, campaign managers and blasters. */
    private function authorizeView(): void
    {
        if (! $this->audience->canOpenPage(backpack_user())) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }
    }
}
