<?php

namespace App\Http\Controllers\Admin\Sales\Enquiry;

use App\Models\CRM\Campaign;
use App\Models\CRM\CreFollowup;
use App\Models\CRM\Enquiry;
use App\Models\CRM\EnquiryFollowup;
use App\Models\CRM\FinanceExchangeFollowup;
use App\Models\CRM\OtfBooking;
use App\Models\Module\Booking\Booking;
use App\Models\Module\Booking\Financier;
use App\Models\Vehicle\Variant;
use App\Services\EnquiryReferenceService;
use App\Services\OrgService;
use App\Services\Sales\Booking\BookingExchangeService;
use App\Services\Sales\Enquiry\EnquiryFinanceService;
use App\Services\Sales\Enquiry\EnquiryListService;
use App\Services\Sales\Enquiry\EnquiryWriteService;
use App\Support\Facades\DataScope;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Prologue\Alerts\Facades\Alert;
use Throwable;

/**
 * Sales → Enquiries: the enquiry lists (main, duplicate, lost, reference, virtual, WhatsApp, exchange, finance), the form, view and imports.
 */
class EnquiryCrudController extends CrudController
{
    use CreateOperation, DeleteOperation, ListOperation, UpdateOperation {
        ListOperation::search as protected traitSearch;
        ListOperation::showDetailsRow as protected traitShowDetailsRow;
    }

    /** Inject the services this controller uses. */
    public function __construct(protected EnquiryReferenceService $enquiryRef, protected EnquiryListService $listService, protected EnquiryWriteService $writeService)
    {
        parent::__construct();
    }

    /** Backpack set-up of the enquiry screens: model, route and entity names. */
    public function setup()
    {
        CRUD::setModel(Enquiry::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/sales/enquiry');
        CRUD::setEntityNameStrings('enquiry', 'enquiries');
    }

    /**
     * Overrides DeleteOperation's default destroy() to add a permission gate.
     * See the bug log (git history of docs/bugs) BUG-047: the trait default has no explicit
     * access condition beyond Backpack's own allowAccess('delete') (granted
     * automatically by setupDeleteDefaults()), so without this override any
     * authenticated backpack user could delete any enquiry.
     */
    public function destroy($id)
    {
        if (! backpack_user()->can('sls.enqr.dl')) {
            abort(403, 'Unauthorized. You do not have permission to delete enquiries.');
        }

        $this->crud->hasAccessOrFail('delete');

        $id = $this->crud->getCurrentEntryId() ?: $id;

        return $this->crud->delete($id);
    }

    /**
     * Overrides ListOperation's search()/showDetailsRow() to add a permission gate.
     * See the bug log (git history of docs/bugs) BUG-047: both trait defaults only call
     * hasAccessOrFail('list'), which setupListDefaults() grants automatically,
     * so without this override they bypassed every inline check added elsewhere
     * in this controller.
     */
    public function search()
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return $this->traitSearch();
    }

    /** The expandable detail row of one enquiry (needs `sls.enqr.vw`). */
    public function showDetailsRow($id)
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return $this->traitShowDetailsRow($id);
    }

    protected function setupListOperation()
    {
        $this->crud->setListView('admin.sales.enquiry.list');
    }

    // EXACT MODIFIED CODE
    // 1. Refactor getBaseQuery() to enforce global is_active routing
    // Around Line 240

    /** The duplicate-enquiries grid page (needs `sls.enqr.vw`). */
    public function duplicateEnquiryList()
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return $this->renderGridPage('admin.sales.enquiry.enquiry-grid', 'Duplicate Enquiries', 'duplicate');
    }

    /** The "New Enquiry Feedback" grid: enquiries without a CRE follow-up yet (needs `sls.enqr.vw`, DEC-131). */
    public function newEnquiryFeedbackList()
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return $this->renderGridPage('admin.sales.enquiry.enquiry-grid', 'New Enquiry Feedback', 'new_enquiry_feedback');
    }

    /** The lost-enquiries grid page (needs `sls.enqr.vw`). */
    public function lostEnquiriesList()
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return $this->renderGridPage('admin.sales.enquiry.enquiry-grid', 'Lost Enquiries', 'lost-enquiries');
    }

    /** The enquiry list screen (needs `sls.enqr.vw`). */
    public function index()
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        $this->crud->setListView('admin.sales.enquiry.list');

        $filters = [
            'missed_fup',
            'today_fup',
            'birthday',
            'anniversary',
            'exchange',
            'pending_eval',
            'delayed',
            'wrong_assign',
            'finance',
            'stage_mismatch',
            'lost_verif',
        ];

        $highlightCounts = Cache::remember('enquiry_highlight_counts:'.DataScope::current()->hash(), now()->addMinutes(2),   // per data scope (DEC-071)
            function () use ($filters) {
                $counts = [];
                foreach ($filters as $filter) {
                    $query = Enquiry::query();
                    OrgService::applyHighlightFilter($query, $filter);
                    $counts[$filter] = $query->count();
                }

                return $counts;
            });

        return view('admin.sales.enquiry.list', [
            'title' => 'Master Enquiry List',
            'gridConfig' => [
                'columns' => $this->listService->getColumns('all'),
                'defaultColumns' => $this->listService->getDefaultColumns(),
                'data' => [],
            ],
            'highlightCounts' => $highlightCounts,
        ]);
    }

    /** Server-side grid data (rows, filters, sort, paging) of an enquiry list (needs `sls.enqr.vw`). */
    public function data(Request $request)
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        $startRow = max(0, (int) $request->input('startRow', 0));

        // NEW: Check if the frontend is actually requesting pagination chunks
        $hasPagination = $request->has('endRow');
        $limit = $hasPagination ? (max(1, (int) $request->input('endRow')) - $startRow) : null;

        $searchText = trim((string) $request->input('searchText', ''));
        $highlightFilter = trim((string) $request->input('highlightFilter', ''));
        $filterModel = (array) $request->input('filterModel', []);
        $listType = trim((string) $request->input('list_type', 'all'));

        $query = $this->listService->getBaseQuery($listType);

        if ($listType === 'otf') {
            $this->listService->applyOtfSearch($query, $searchText);
            $this->listService->applyOtfFilter($query, $filterModel);
            $this->listService->applyOtfSort($query, (array) $request->input('sortModel', []));
        } else {
            $this->listService->applyEnquirySearch($query, $searchText);
            $this->listService->applyEnquirySort($query, (array) $request->input('sortModel', []));
            $this->listService->applyEnquiryFilter($query, $filterModel);
            OrgService::applyHighlightFilter($query, $highlightFilter);
        }

        $total = (clone $query)->count();
        $mapType = $this->listService->resolveMapType($listType);
        $lookups = $this->listService->getEnquiryLookupMaps();
        $lookups['listType'] = $listType;   // DEC-361: the Xceler8 Fresh list adds a Call button to its rows

        // NEW: If no pagination limits are sent (Client-Side Model), fetch everything
        if ($hasPagination) {
            $pageRows = $query->skip($startRow)->take($limit)->get();
        } else {
            $pageRows = $query->get();
        }

        if ($listType !== 'otf') {
            $lookups['creFups'] = $this->listService->getLatestCreFups($pageRows->pluck('id')->all());
            $lookups['existingQuotations'] = $this->listService->getExistingQuotations($pageRows->pluck('id')->all());
        }

        $gridData = $pageRows
            ->map(fn ($e, $i) => $this->listService->mapData($e, $startRow + $i, $mapType, $lookups))
            ->all();

        return response()->json(['rows' => $gridData, 'lastRow' => $total]);
    }

    /** Export the filtered enquiry list (needs `sls.enqr.ex`). */
    public function export(Request $request)
    {
        if (! backpack_user()->can('sls.enqr.ex')) {
            abort(403, 'Unauthorized. You do not have permission to export enquiries.');
        }

        $searchText = trim((string) $request->input('searchText', ''));
        $highlightFilter = trim((string) $request->input('highlightFilter', ''));
        $filterModel = json_decode((string) $request->input('filterModel', '{}'), true) ?: [];
        $listType = trim((string) $request->input('list_type', 'all'));

        $query = $this->listService->getBaseQuery($listType);

        if ($listType === 'otf') {
            $this->listService->applyOtfSearch($query, $searchText);
            $this->listService->applyOtfFilter($query, $filterModel);
            $this->listService->applyOtfSort($query, (array) $request->input('sortModel', []));
            $query->orderByDesc('crm_booking.id');
        } else {
            $this->listService->applyEnquirySearch($query, $searchText);
            $this->listService->applyEnquirySort($query, (array) $request->input('sortModel', []));
            $this->listService->applyEnquiryFilter($query, $filterModel);
            OrgService::applyHighlightFilter($query, $highlightFilter);
            $query->orderByDesc('created_at');
        }

        $mapType = $this->listService->resolveMapType($listType);
        $columns = array_values(array_filter(
            $this->listService->getColumns($mapType),
            fn ($col) => ($col['field'] ?? null) !== 'action'
        ));

        $lookups = $this->listService->getEnquiryLookupMaps();

        $fileName = $listType === 'otf'
            ? 'otf-bookings-'.now()->format('Y-m-d_His').'.csv'
            : 'enquiries-'.now()->format('Y-m-d_His').'.csv';

        return response()->streamDownload(function () use ($query, $columns, $mapType, $lookups) {
            $out = fopen('php://output', 'w');

            fputcsv($out, array_merge(['S.No.'], array_map(fn ($c) => $c['headerName'], $columns)));

            $serial = 0;
            $query->chunk(500, function ($chunk) use ($out, &$serial, $columns, $mapType, $lookups) {
                if ($mapType !== 'otf') {
                    $lookups['creFups'] = $this->listService->getLatestCreFups($chunk->pluck('id')->all());
                    $lookups['existingQuotations'] = $this->listService->getExistingQuotations($chunk->pluck('id')->all());
                }
                foreach ($chunk as $e) {
                    $rowData = $this->listService->mapData($e, $serial, $mapType, $lookups);
                    $serial++;
                    fputcsv($out, array_merge(
                        [$serial],
                        array_map(fn ($c) => $rowData[$c['field']] ?? '', $columns)
                    ));
                }
            });

            fclose($out);
        }, $fileName, ['Content-Type' => 'text/csv']);
    }

    /**
     * BUG-046: route existed with no matching method. Confirmed via 7 live views'
     * "Export" buttons all hardcoding 'sales/enquiry/export-legacy' (not dead code despite the
     * route's "-legacy" name) - export() already accepts the exact same searchText/list_type
     * params these buttons send, so this aliases the working method rather than duplicating it.
     */
    public function exportData(Request $request)
    {
        return $this->export($request);
    }

    /**
     * BUG-046: route existed with no matching method. Alias of the real, working data() method -
     * same params/shape, matching the route comment's own description of grid-data-legacy as
     * data()'s superseded predecessor.
     */
    public function gridData(Request $request)
    {
        return $this->data($request);
    }

    /** The reference-enquiries grid page (needs `sls.enqr.vw`). */
    public function referenceList()
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return $this->renderGridPage('admin.sales.enquiry.reference-enquiry', 'Reference Enquiries', 'reference');
    }

    /** The virtual-number enquiries grid page (needs `sls.enqr.vw`). */
    public function virtualNumberList()
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return $this->renderGridPage('admin.sales.enquiry.virtual-number-enquiry', 'Virtual Number Enquiries', 'virtual');
    }

    /** The hyperlocal enquiries grid page (needs `sls.enqr.vw`). */
    public function hyperlocalList()
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        $this->crud->hasAccessOrFail('list');

        $count = Enquiry::query()->where('is_active', 1)->hyperlocal()->count();   // the list's own rows (BT-110)

        return $this->renderGridPage(
            'admin.sales.enquiry.hyperlocal-enquiry',
            'Hyperlocal Enquiries ('.$count.')',
            'hyperlocal'
        );
    }

    /** The WhatsApp-campaign enquiries grid page (needs `sls.enqr.vw`). */
    public function whatsappCampaignList()
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return $this->renderGridPage('admin.sales.enquiry.whatsapp-campaign-enquiry', 'WhatsApp Campaign Enquiries', 'whatsapp');
    }

    /** The assigned long-form enquiries grid page (needs `sls.enqr.vw`). */
    public function assignedLongList()
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return $this->renderGridPage('admin.sales.enquiry.enquiry-grid', 'Assigned Long Enquiries', 'assigned_long');
    }

    /** The unassigned long-form enquiries grid page (needs `sls.enqr.vw`). */
    public function unassignedLongList()
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return $this->renderGridPage('admin.sales.enquiry.enquiry-grid', 'Unassigned Long Enquiries', 'unassigned_long');
    }

    /** The assigned quick enquiries grid page (needs `sls.enqr.vw`). */
    public function assignedQuickList()
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return $this->renderGridPage('admin.sales.enquiry.enquiry-grid', 'Assigned Quick Enquiries', 'assigned_quick');
    }

    /** The unassigned quick enquiries grid page (needs `sls.enqr.vw`). */
    public function unassignedQuickList()
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return $this->renderGridPage('admin.sales.enquiry.enquiry-grid', 'Unassigned Quick Enquiries', 'unassigned_quick');
    }

    /** The "interested in exchange" dashboard grid (needs `sls.enqr.vw`). */
    public function exchangeEnquiryList()
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return $this->renderGridPage('admin.sales.enquiry.exchange', 'Int in Exchange Dashboard', 'exchange');
    }

    /** The "interested in scrappage" dashboard grid (needs `sls.enqr.vw`). */
    public function scrappageEnquiryList()
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return $this->renderGridPage('admin.sales.enquiry.exchange', 'Int in Scrappage Dashboard', 'scrappage');
    }

    /** The "not interested in exchange" dashboard grid (needs `sls.enqr.vw`). */
    public function exchangeNotInterestedList()
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return $this->renderGridPage('admin.sales.enquiry.exchange', 'Not Interested in Exchange Dashboard', 'exchange_not_interested');
    }

    /** The "interested in finance" enquiries grid (needs `sls.enqr.vw`). */
    public function financeEnquiryList()
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return $this->renderGridPage('admin.sales.enquiry.finance-list', 'Enquiries - Int in Finance', 'finance');
    }

    /** The "not interested in finance" enquiries grid (needs `sls.enqr.vw`). */
    public function financeNotInterestedList()
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return $this->renderGridPage('admin.sales.enquiry.finance-list', 'Enquiries - Finance Not Interested', 'finance_not_interested');
    }

    private function renderGridPage(string $view, string $title, string $listType)
    {
        $this->crud->hasAccessOrFail('list');
        $this->crud->setListView($view);

        $mapType = $this->listService->resolveMapType($listType);
        $columnsType = in_array($mapType, ['quick', 'long']) ? 'all' : $mapType;

        return view($view, [
            'title' => $title,
            'listType' => $listType,
            'segments' => OrgService::segments(),
            'gridConfig' => [
                'list_type' => $listType,
                'columns' => $this->listService->getColumns($columnsType),
                'defaultColumns' => $this->listService->getDefaultColumns(),
            ],
        ]);
    }

    /** The new-enquiry form (needs `sls.enqr.cr`). */
    public function create()
    {
        if (! backpack_user()->can('sls.enqr.cr')) {
            abort(403, 'Unauthorized. You do not have permission to create enquiries.');
        }

        return view('admin.sales.enquiry.create', [
            'title' => 'Add New Enquiry',
            'enquiry' => null,
            'fups' => [],
            'creFups' => [],
        ] + $this->getEnquiryFormData());
    }

    /** The reference-enquiry form (needs `sls.enqr.cr`). */
    public function createReference()
    {
        if (! backpack_user()->can('sls.enqr.cr')) {
            abort(403, 'Unauthorized. You do not have permission to create enquiries.');
        }

        return view('admin.sales.enquiry.reference-create', [
            'title' => 'Add Reference Enquiry',
            'enquiry' => null,
            'fups' => [],
            'creFups' => [],
        ] + $this->getEnquiryFormData());
    }

    /** The edit form of one enquiry (needs `sls.enqr.ed`). */
    public function edit($id)
    {
        if (! backpack_user()->can('sls.enqr.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit enquiries.');
        }

        $data = $this->getEnquiryFormData();
        $data['title'] = 'Edit Enquiry';
        $enquiry = Enquiry::with(['campaign', 'segment', 'model', 'variant', 'color'])->findOrFail($id);

        $fups = [];
        if (strtoupper($enquiry->current_origin ?? '') === 'LONG') {
            $fups = EnquiryFollowup::withTrashed()   // BT-005
                ->where('enquiry_no', $enquiry->enquiry_no)
                ->orderBy('id', 'asc')
                ->toBase()->get();
        }

        $x8EnqNo = $this->enquiryRef->fromReference($enquiry->id);
        $legacyEnqNo = 'XENQ-'.$x8EnqNo;

        $creFups = CreFollowup::withTrashed()   // BT-005
            ->whereIn('x8_enq_no', [(string) $x8EnqNo, $legacyEnqNo])
            ->where('cre_fup_deviation_stage', '!=', 'OPEN_FOLLOW_UP')
            ->orderBy('id', 'asc')
            ->toBase()->get();

        // Fetch the new Finance & Exchange Follow-ups
        $enqNoFallback = $enquiry->enquiry_no ?? $enquiry->oem_enquiry_no ?? $this->enquiryRef->toReference($enquiry->id);
        $finExchFups = FinanceExchangeFollowup::withTrashed()   // BT-005
            ->where('enq_no', $enqNoFallback)
            ->orderBy('created_at', 'desc')
            ->toBase()->get();

        $data['enquiry'] = $enquiry;
        $data['fups'] = $fups;
        $data['creFups'] = $creFups;
        // Split them by remark_type to pass to the view
        $data['exchangeFups'] = $finExchFups->where('remark_type', 2);
        $data['financeFups'] = $finExchFups->where('remark_type', 1);

        return view('admin.sales.enquiry.create', $data);
    }

    /** The read-only view of one enquiry (needs `sls.enqr.vw`). */
    public function showEnquiry($id)
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        $data = $this->getEnquiryFormData();
        $enquiry = Enquiry::with(['campaign', 'segment', 'model', 'variant', 'color'])->findOrFail($id);

        $fups = [];
        if (strtoupper($enquiry->current_origin ?? '') === 'LONG') {
            $fups = EnquiryFollowup::withTrashed()   // BT-005
                ->where('enquiry_no', $enquiry->enquiry_no)
                ->orderBy('id', 'asc')
                ->toBase()->get();
        }

        $x8EnqNo = $this->enquiryRef->fromReference($enquiry->id);
        $legacyEnqNo = 'XENQ-'.$x8EnqNo;

        $creFups = CreFollowup::withTrashed()   // BT-005
            ->whereIn('x8_enq_no', [(string) $x8EnqNo, $legacyEnqNo])
            ->whereRaw("IFNULL(cre_fup_deviation_stage, '') != 'OPEN_FOLLOW_UP'")
            ->orderBy('id', 'asc')
            ->toBase()->get();

        // Fetch the new Finance & Exchange Follow-ups to prevent view crashes
        $enqNoFallback = $enquiry->enquiry_no ?? $enquiry->oem_enquiry_no ?? $this->enquiryRef->toReference($enquiry->id);
        $finExchFups = FinanceExchangeFollowup::withTrashed()   // BT-005
            ->where('enq_no', $enqNoFallback)
            ->orderBy('created_at', 'desc')
            ->toBase()->get();

        $data['title'] = 'View Enquiry';
        $data['enquiry'] = $enquiry;
        $data['fups'] = $fups;
        $data['creFups'] = $creFups;
        $data['exchangeFups'] = $finExchFups->where('remark_type', 2);
        $data['financeFups'] = $finExchFups->where('remark_type', 1);

        return view('admin.sales.enquiry.view', $data);
    }

    /** Save a new enquiry from the form (needs `sls.enqr.cr`). */
    public function store(Request $request)
    {
        if (! backpack_user()->can('sls.enqr.cr')) {
            abort(403, 'Unauthorized. You do not have permission to create enquiries.');
        }

        try {
            $enquiry = $this->writeService->create($request->all());   // DEC-180: rules in EnquiryService

            Alert::success(__('sales.flash.enquiry_created_successfully'))->flash();

            $source = strtoupper($enquiry->source_code ?? '');
            $origin = strtoupper($enquiry->current_origin ?? '');

            if ($source === 'REFERENCE') {
                return redirect(backpack_url('sales/enquiry/reference'));
            } elseif ($source === 'WHATSAPP') {
                return redirect(backpack_url('sales/enquiry/whatsapp-campaign'));
            } elseif ($source === 'HYPERLOCAL') {
                return redirect(backpack_url('sales/enquiry/hyperlocal'));
            } elseif ($origin === 'VIRTUAL') {
                return redirect(backpack_url('sales/enquiry/virtual-number'));
            }

            return redirect(backpack_url('sales/enquiry/xceler8'));
        } catch (Throwable $e) {
            Log::error($e->getMessage());
            throw $e;
        }
    }

    /** Save the changes to one enquiry (needs `sls.enqr.ed`). */
    public function update(Request $request, $id)
    {
        if (! backpack_user()->can('sls.enqr.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit enquiries.');
        }

        $enquiry = Enquiry::findOrFail($id);
        $this->writeService->update($enquiry, $request->all());   // DEC-180: rules in EnquiryService

        Alert::success(__('sales.flash.enquiry_updated_successfully'))->flash();

        // --- DYNAMIC REDIRECT LOGIC ---
        // 1. Try to return to the exact previous list using http_referrer
        if ($request->filled('http_referrer') && ! str_contains($request->http_referrer, '/edit')) {
            return redirect($request->http_referrer);
        }

        // 2. Fallback routing based on enquiry traits if referrer is missing or invalid
        $source = strtoupper($enquiry->source_code ?? '');
        $origin = strtoupper($enquiry->current_origin ?? '');

        if ($source === 'REFERENCE') {
            return redirect(backpack_url('sales/enquiry/reference'));
        } elseif ($source === 'WHATSAPP') {
            return redirect(backpack_url('sales/enquiry/whatsapp-campaign'));
        } elseif ($source === 'HYPERLOCAL') {
            return redirect(backpack_url('sales/enquiry/hyperlocal'));
        } elseif ($origin === 'VIRTUAL') {
            return redirect(backpack_url('sales/enquiry/virtual-number'));
        } elseif ($origin === 'XCELER8') {
            return redirect(backpack_url('sales/enquiry/xceler8'));   // BUG-285: was the master list
        }

        // 3. Default fallback
        return redirect(backpack_url('sales/enquiry'));
    }

    /**
     * The exchange / scrappage form of one enquiry (needs `sls.enqr.ed`). DEC-172 (owner 17-10): the booking Exchange
     * page — the booking's own once the enquiry is booked, else the same page in enquiry mode.
     */
    public function exchangeEnquiryEdit($id, EnquiryFinanceService $finances, BookingExchangeService $exchanges)
    {
        if (! backpack_user()->can('sls.enqr.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit enquiries.');
        }

        $enquiry = Enquiry::findOrFail($id);

        $booking = $finances->bookingFor($enquiry);
        if ($booking && backpack_user()->can('sls.bkng.exchange')) {
            return redirect()->route('sales.booking.exchange.edit', $booking->id);
        }

        return view('admin.sales.booking.exch-edit', $this->enquiryExchangePage($enquiry, $exchanges, readOnly: false));
    }

    /**
     * DEC-172: the booking Exchange page's data for an enquiry that is not booked yet — an unsaved booking carrying the
     * enquiry id, so `BookingExchangeService::resolveEditData()` fills the page from the enquiry; its exchange
     * follow-ups and the enquiry save route.
     *
     * @return array<string, mixed>
     */
    private function enquiryExchangePage(Enquiry $enquiry, BookingExchangeService $exchanges, bool $readOnly): array
    {
        $booking = new Booking;
        $booking->enq_no = (string) $enquiry->id;

        return ['booking' => $booking] + $exchanges->resolveEditData($booking) + [
            'exchangeContext' => 'enquiry',
            'readOnly' => $readOnly,
            'formAction' => route('sales.enquiry.exchange.update', $enquiry->id),
            'followups' => FinanceExchangeFollowup::withTrashed()   // BT-005
                ->where('enq_no', app(EnquiryFinanceService::class)->keyFor($enquiry))
                ->where('remark_type', 2)
                ->orderByDesc('created_at')
                ->toBase()->get(),
        ];
    }

    /** Save the exchange / scrappage details of one enquiry (needs `sls.enqr.ed`). */
    public function exchangeEnquiryUpdate(Request $request, $id)
    {
        if (! backpack_user()->can('sls.enqr.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit enquiries.');
        }

        $enquiry = Enquiry::findOrFail($id);

        // DEC-172: the booking Exchange page posts its own field names; the enquiry columns are the same data
        $fields = [
            'brand_make' => 'enum_master1', 'brand_model' => 'vehicle_details', 'consid_brand2' => 'enum_master2',
            'consid_model2' => 'vehicle_details2', 'vehicle_no' => 'registration_no', 'make_year' => 'manufacturing_year',
            'odo_reading' => 'odometer_reading', 'expected_price' => 'expected_price', 'offered_price' => 'offered_price',
            'exchange_bonus' => 'exchange_bonus',
        ];
        $details = [];
        foreach ($fields as $column => $input) {
            if ($request->has($input) || $request->has($column)) {
                $details[$column] = $request->input($input, $request->input($column));
            }
        }

        $this->writeService->saveExchange($enquiry, $details, $request->input('remark', $request->input('remarks')));   // DEC-169 slice B2

        Alert::success(__('sales.flash.exchange_details_updated_successfully'))->flash();

        if ($enquiry->purchase_type === 'Scrappage') {
            return redirect(backpack_url('sales/enquiry/exchange/int-in-scrappage'));
        }

        return redirect(backpack_url('sales/enquiry/exchange/int-in-exchange'));
    }

    /**
     * The finance form of one enquiry (needs `sls.enqr.ed`). DEC-172 (owner 17-10): the booking Finance page — the
     * booking's own once the enquiry is booked, else the same page in enquiry mode.
     */
    public function financeEnquiryEdit($id, EnquiryFinanceService $finances)
    {
        if (! backpack_user()->can('sls.enqr.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit enquiries.');
        }

        $enquiry = Enquiry::with(['segment', 'model', 'variant'])->findOrFail($id);

        $booking = $finances->bookingFor($enquiry);
        if ($booking && backpack_user()->can('sls.bkng.finance')) {
            return redirect()->route('sales.booking.finance.edit', $booking->id);
        }

        return view('admin.sales.booking.finance-edit', $this->enquiryFinancePage($enquiry, $finances, readOnly: false));
    }

    /**
     * DEC-172: the booking Finance page's data for an enquiry that is not booked yet — the enquiry as the header, its
     * finance row, the financiers, its finance follow-ups and the enquiry save route.
     *
     * @return array<string, mixed>
     */
    private function enquiryFinancePage(Enquiry $enquiry, EnquiryFinanceService $finances, bool $readOnly): array
    {
        return [
            'booking' => (object) [
                'id' => null, 'name' => $enquiry->name, 'model_code' => $enquiry->model_code, 'variant_code' => $enquiry->variant_code,
                'fin_mode' => $finances->modeName($enquiry->fin_mode), 'financier' => $enquiry->financier,
            ],
            'finance' => $finances->rowFor($enquiry),
            'data' => ['financiers' => Financier::select('id', 'name', 'short_name')->get()->toArray()],
            'dsaname' => '',
            'financeContext' => 'enquiry',
            'readOnly' => $readOnly,
            'formAction' => route('sales.enquiry.finance.update', $enquiry->id),
            'followups' => FinanceExchangeFollowup::withTrashed()   // BT-005
                ->where('enq_no', $finances->keyFor($enquiry))
                ->where('remark_type', 1)
                ->orderByDesc('created_at')
                ->toBase()->get(),
        ];
    }

    /**
     * The read-only exchange / scrappage view of one enquiry (needs `sls.enqr.vw`). DEC-172: the booking's Exchange page
     * once booked, else the booking Exchange page read-only in enquiry mode.
     */
    public function exchangeEnquiryView($id, EnquiryFinanceService $finances, BookingExchangeService $exchanges)
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        $enquiry = Enquiry::findOrFail($id);

        $booking = $finances->bookingFor($enquiry);
        if ($booking && backpack_user()->can('sls.bkng.exchange')) {
            return redirect()->route('sales.booking.exchange.edit', $booking->id);
        }

        return view('admin.sales.booking.exch-edit', $this->enquiryExchangePage($enquiry, $exchanges, readOnly: true));
    }

    /**
     * The read-only finance view of one enquiry (needs `sls.enqr.vw`). DEC-172: the booking's finance view once booked,
     * else the booking Finance page read-only in enquiry mode.
     */
    public function financeEnquiryView($id, EnquiryFinanceService $finances)
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        $enquiry = Enquiry::with(['segment', 'model', 'variant'])->findOrFail($id);

        $booking = $finances->bookingFor($enquiry);
        if ($booking && backpack_user()->can('sls.bkng.finance')) {
            return redirect()->route('sales.booking.finance.view', $booking->id);
        }

        return view('admin.sales.booking.finance-edit', $this->enquiryFinancePage($enquiry, $finances, readOnly: true));
    }

    /** Save the finance details of one enquiry, with the instrument proof upload (needs `sls.enqr.ed`). */
    public function financeEnquiryUpdate(Request $request, $id, EnquiryFinanceService $finances)
    {
        if (! backpack_user()->can('sls.enqr.ed')) {
            abort(403, 'Unauthorized. You do not have permission to edit enquiries.');
        }

        $enquiry = Enquiry::findOrFail($id);
        $enqNo = $finances->keyFor($enquiry);   // DEC-172: one key for the row and its follow-ups

        // BUG-257 (DEC-150): the form's rules are checked on the server too; the save lives in the service
        $hasProof = (bool) $finances->rowFor($enquiry)?->documentUrl('instrument_proof');
        $finances->validate($request->all(), $hasProof);
        $notInterested = $finances->save($enquiry, (string) $enqNo, $request->all(), $request->file('instrument_proof'), backpack_auth()->id());

        Alert::success(__('sales.flash.finance_details_updated_successfully'))->flash();

        return redirect(backpack_url($notInterested ? 'sales/enquiry/finance/not-interested' : 'sales/enquiry/finance/int-in-finance'));
    }

    /** Save a new reference enquiry (needs `sls.enqr.cr`). */
    public function storeReference(Request $request)
    {
        if (! backpack_user()->can('sls.enqr.cr')) {
            abort(403, 'Unauthorized. You do not have permission to create enquiries.');
        }

        try {
            $this->writeService->createReference($request->all());   // DEC-180: the reference profile of EnquiryService

            Alert::success(__('sales.flash.reference_enquiry_created_successfully'))->flash();

            return redirect(backpack_url('sales/enquiry/reference'));
        } catch (Throwable $e) {
            Log::error($e->getMessage());
            throw $e;
        }
    }

    private function getEnquiryFormData()
    {
        $kw = fn ($k) => OrgService::keywordValueByCode($k);

        return [
            'segments' => OrgService::segments(),
            'models' => [],
            'variants' => [],
            'colors' => [],
            'locations' => [],
            'saleconsultants' => OrgService::getUsers(desigCode: OrgService::salesConsultantDesignations()),
            'branches' => OrgService::branches(),
            // 'campaigns' => Campaign::orderBy('name')->pluck('name')->toArray(),
            'campaigns' => Campaign::where('forever', 1)
                ->orWhereDate('end_date', '>=', Carbon::today())
                ->orderBy('name')
                ->pluck('name')
                ->toArray(),
            'likely_purchase_dates' => $kw('LIKELY_PURCHASE_DAY'),
            'enquiry_types' => $kw('ENQ_TYPE'),
            'activity_types' => $kw('ACTIVITY_TYPE'),
            'follow_up_types' => $kw('FOLLOW_UP_TYPE'),
            'occupation_types' => $kw('OCCUPATION_TYPE'),
            'occupation_sub_types' => $kw('OCCUPATION_SUB_TYPE'),
            'customer_types' => $kw('CUSTOMER_TYPE'),
            'genders' => $kw('GENDER'),
            'marital_statuses' => $kw('MARITAL_STATUS'),
            'age_groups' => $kw('AGE_GROUP'),
            'usage_areas' => $kw('USAGE_AREA'),
            'km_travelled_daily' => $kw('KM_TRAVELLED_DAILY'),
            'application_types' => $kw('APPLICATION_TYPE'),
            'applications' => $kw('APPLICATION'),
            'call_nature_virtual' => $kw('CALL_NATURE_VIRTUAL'),
            'sc_fup_remarks' => $kw('SC_FUP_REMARKS'),
            'sc_fup_remarks_types' => $kw('SC_FUP_REMARKS_TYPE'),
            'deviation_stages' => $kw('DEVIATION_STAGE'),
            'enquiry_stages' => $kw('ENQ_STAGE'),
            'customer_stages' => $kw('CUSTOMER_STAGE'),
            'purchase_types' => $kw('PURCHASE_TYPE'),
            'enquiry_sources' => $kw('ENQ_SOURCE'),
            'enquiry_sub_sources' => $kw('ENQ_SUB_SOURCE'),
            'existing_car_oems' => $kw('EXISTING_CAR_OEM'),
            'existing_car_models' => $kw('EXISTING_CAR_MODEL'),
            'existing_car_variants' => $kw('EXISTING_CAR_VARIANT'),
            'fuel_types' => $kw('FUEL_TYPE'),
            'transmission_types' => $kw('TRANSMISSION_TYPE'),
            'finance_types' => $kw('FINANCE_TYPE'),
            'purchase_reasons' => $kw('PURCHASE_REASON'),
            'financiers' => collect(Financier::select('id', 'name', 'short_name')->get()->toArray())->map(fn ($f) => (object) $f),
            'finance_modes' => $kw('FIN_MODE'),
            'care_of_types' => $kw('CARE_OF_TYPE'),
            'referred_by_types' => $kw('REFERRED_BY'),
            'lost_reasons' => $kw('LOST_REASON'),
            'lost_sub_reasons' => array_merge($kw('LOST_SUBREASON') ?: [], $kw('LOST_SUB_REASON') ?: []),
        ];
    }

    /** Admin action — GET /admin/sales/enquiry/sales-consultants (route `sales.enquiry.get-sales-consultants`), gate `sls.enqr.vw`. */
    public function getSalesConsultants(Request $request)
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return response()->json(OrgService::salesConsultants($request->input('branch_code', 'ALL')));
    }

    /** AJAX: the variants of a model (needs `sls.enqr.vw`). */
    public function getVariants($modelCode)
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return response()->json(OrgService::variants($modelCode));
    }

    /** AJAX: the colours of a variant (needs `sls.enqr.vw`). */
    public function getColors($variantCode)
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return response()->json(OrgService::colors($variantCode));
    }

    /** AJAX: the models of a segment (needs `sls.enqr.vw`). */
    public function getModels(string $segmentCode)
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return response()->json(OrgService::models($segmentCode));
    }

    /** AJAX: the locations of a branch (needs `sls.enqr.vw`). */
    public function getLocations($branchCode)
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return response()->json(OrgService::locations($branchCode));
    }

    /** AJAX: the look-up values of a keyword (needs `sls.enqr.vw`). */
    public function getKeywordValues($keyword, $parent, Request $request)
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return response()->json(
            OrgService::keywordValueByParentCode($keyword, $parent, $request->query('parent_keyword'))
        );
    }

    /** AJAX: the people a reference enquiry can point to, by type and mobile (needs `sls.enqr.vw`). */
    public function getReferenceUsers(Request $request)
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return response()->json(OrgService::getReferenceUsers(
            (string) $request->input('type', ''),
            (string) $request->input('mobile', '')
        ));
    }

    /** AJAX: post office, district and state of a pincode (needs `sls.enqr.vw`). */
    public function locationByPincode(Request $request)
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return response()->json(OrgService::getLocationByPincode($request->pincode));
    }

    /**
     * AJAX: whether the mobile already has an open enquiry in the segment — across every branch (DEC-071; needs `sls.enqr.vw`).
     */
    public function checkDuplicateEnquiry(Request $request)
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        // duplicate check across every branch, not just the user's scope (DEC-071)
        $enquiry = Enquiry::withoutDataScope()->where('mobile', $request->mobile)->where('segment_code', $request->segment_code)->first();

        return response()->json([
            'exists' => (bool) $enquiry,
            'enquiry_no' => $enquiry?->enquiry_no,
            'id' => $enquiry?->id,
        ]);
    }

    /** The OTF bookings grid page (needs `sls.enqr.vw`). */
    public function otfBookingsList()
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return $this->renderGridPage('admin.sales.enquiry.otf-bookings', 'OTF Bookings', 'otf');
    }

    /** The read-only view of one OTF booking (needs `sls.enqr.vw`). */
    public function showOtf($id)
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        $this->crud->hasAccessOrFail('list');

        // Fetch the OTF booking from crm_booking table
        $otf = OtfBooking::withTrashed()->where('id', $id)->toBase()->first();   // BT-005
        if (! $otf) {
            abort(404, 'OTF Booking not found.');
        }

        // Resolve vehicle details based on oem_code
        $vehicle = $this->listService->resolveVehicleFromOemCode($otf->oem_code);

        // Resolve SC details using existing mappings
        $lookups = $this->listService->getEnquiryLookupMaps();
        $scByCode = $lookups['scByCode'] ?? [];
        $scByMileId = $lookups['scByMileId'] ?? [];

        $scDisplay = '—';
        $scBranch = '—';
        $scLocation = '—';
        $scMileIdStr = $otf->sc_mile_id ?? '—'; // Default fallback

        // If sc_mile_id stores a code, resolve it from scByCode first
        $matchedSc = null;
        if (! empty($otf->sc_mile_id)) {
            if (isset($scByCode[$otf->sc_mile_id])) {
                $matchedSc = $scByCode[$otf->sc_mile_id];
            } elseif (isset($scByMileId[$otf->sc_mile_id])) {
                $matchedSc = $scByMileId[$otf->sc_mile_id];
            }
        }

        if ($matchedSc) {
            $scDisplay = ($matchedSc['display_name'] ?? '').' - '.($matchedSc['emp_code'] ?? '');
            // Extract the actual Mile ID/Employee Code
            $scMileIdStr = $matchedSc['emp_code'] ?? $matchedSc['mile_id'] ?? $otf->sc_mile_id;
            $scBranch = OrgService::branchName($matchedSc['primary_branch_code'] ?? '');
            $scLocation = OrgService::locationName($matchedSc['primary_loc_code'] ?? '');
        }

        return view('admin.sales.enquiry.showOtf', compact('otf', 'vehicle', 'scDisplay', 'scBranch', 'scLocation', 'scMileIdStr'));
    }

    /** DEC-171: "Pending in DMS" — Xceler8 enquiries the DMS has not numbered yet (needs `sls.enqr.vw`). */
    public function pendingInDmsList()
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return $this->renderGridPage('admin.sales.enquiry.enquiry-grid', 'Pending in DMS', 'pending_in_dms');
    }

    /** The Xceler8 (app-created) enquiries grid page (needs `sls.enqr.vw`). */
    public function xceler8List()
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        return $this->renderGridPage('admin.sales.enquiry.enquiry-grid', 'Xceler8 Enquiries', 'xceler8');
    }

    /** AJAX: whether the enquiry's vehicle can be quoted (needs `sls.enqr.vw`). */
    public function validateQuotationVehicle($id)
    {
        if (! backpack_user()->can('sls.enqr.vw')) {
            abort(403, 'Unauthorized. You do not have permission to view enquiries.');
        }

        $enquiry = Enquiry::findOrFail($id);

        $missing = [];

        $fields = [
            'segment_code' => 'Segment',
            'model_code' => 'Model',
            'variant_code' => 'Variant',
            'color_code' => 'Color',
        ];

        foreach ($fields as $column => $label) {

            $value = trim((string) ($enquiry->{$column} ?? ''));

            if (
                $value === '' ||
                $value === '0' ||
                strtoupper($value) === 'NULL' ||
                strtoupper($value) === 'N/A' ||
                strtoupper($value) === 'NA' ||
                $value === '—'
            ) {
                $missing[] = $label;
            }
        }

        return response()->json([
            'valid' => empty($missing),
            'missing' => $missing,
        ]);
    }
}
