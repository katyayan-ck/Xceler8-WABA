<?php

declare(strict_types=1);

namespace App\Services\Sales\OemReports;

use App\Services\Sales\Booking\Records\StockRecordService;

/**
 * The catalogue of the OEM report workbooks (DEC-265) — the one definition of every sheet layout the import reads:
 * which workbook it belongs to, its tab names, the table it fills (with the `source` it writes there), the key a row is
 * matched on, whether the table is updated (`upsert`), emptied first (`replace`) or simply added to (`append`, no key
 * yet — DEC-267), an optional column range (two tables on one tab), and its imported columns: field code => [column
 * title, type] or [column title, type, the file title it repeats] (a sheet with the same title twice — DEC-267: the
 * field takes that title's next occurrence; its own title only names it in the registry).
 *
 * Types: `id:N` (identifier kept as text, max N) · `text:N` · `amount` (money, may be negative) · `rate` (percent) ·
 * `qty` (a quantity, 3 decimals) · `int` · `seats` (a whole number from the leading digits — "7SF" = 7, DEC-267) ·
 * `date` · `datetime` · `aadhaar` / `pan` (stored encrypted, DEC-216).
 *
 * The column titles are registered in the Workbook headers registry under the sheet code (`SheetAliases::catalogue()`),
 * so a renamed OEM column is an alias on Utilities → Workbook headers, never a code change. The tables' fields
 * (`OemRecordService::fields()`) and the migration were built from this list.
 *
 *   OemSheets::forWorkbook(OemSheets::MIS);   // sheet code => definition, in workbook order
 */
final class OemSheets
{
    /** The Daily OEM MIS workbook (Rules, Funds, OS, Live Orders). */
    public const MIS = 'mis';

    /** The Retail, Billing & Stock workbook (dealer-system reports; the claims tabs are their own workbook — DEC-296). */
    public const DMS = 'dms';

    /** The Claim Data workbook (Exchange, Corporate, Loyalty, ORC, Online GST, CSD claims — DEC-296). */
    public const CLAIMS = 'claims';

    /** The Concern Data workbook of the Sales page (Pre Sales, Post Sales, ITC — DEC-296). */
    public const CONCERN = 'concern';

    /** The service Business Data workbook from Sarathi (RO Open, Lab, RO Billed, PIR, PRR, PRO — DEC-267, DEC-296). */
    public const SVC = 'svc';

    /** The service Concern Data workbook from Sarathi (WAO, WAC, Concerns — DEC-296). */
    public const SVC_CONCERN = 'svc_concern';

    /** The service Claim Data workbook from Sarathi (the four claim reports and the Index claim rules — DEC-364). */
    public const SVC_CLAIMS = 'svc_claims';

    /** Workbook => its title (file name of the blank export; DEC-296 names). */
    public const WORKBOOKS = [
        self::MIS => 'Daily OEM MIS',
        self::DMS => 'Retail, Billing & Stock',
        self::CLAIMS => 'Claim Data',
        self::CONCERN => 'Concern Data',
        self::SVC => 'Business Data',
        self::SVC_CONCERN => 'Service Concern Data',
        self::SVC_CLAIMS => 'Service Claim Data',
    ];

    /** Table key => entity service class. */
    public const SERVICES = [
        'dealer_codes' => Records\OemDealerCodeService::class,
        'credit_segments' => Records\OemCreditSegmentService::class,
        'funds' => Records\OemFundService::class,
        'outstanding' => Records\OemOutstandingService::class,
        'live_orders' => Records\OemLiveOrderService::class,
        'retail' => Records\OemRetailInvoiceService::class,
        'purchase' => Records\OemPurchaseInvoiceService::class,
        'stock' => StockRecordService::class,
        'claims' => Records\OemClaimService::class,
        // DEC-267: the Sarathi service workbook
        'svc_ro_open' => Records\Service\SvcRoOpenService::class,
        'svc_labour' => Records\Service\SvcLabourService::class,
        'svc_bills' => Records\Service\SvcBillService::class,
        'svc_part_issues' => Records\Service\SvcPartIssueService::class,
        'svc_part_returns' => Records\Service\SvcPartReturnService::class,
        'svc_pending_ros' => Records\Service\SvcPendingRoService::class,
        'svc_wap_feedback' => Records\Service\SvcWapFeedbackService::class,
        // DEC-349: three more sheets of the Service Business Data workbook
        'svc_fsc_matrix' => Records\Service\SvcFscMatrixService::class,
        'svc_udo_claims' => Records\Service\SvcUdoClaimService::class,
        'svc_compensation_claims' => Records\Service\SvcCompensationClaimService::class,
        'svc_concerns' => Records\Service\SvcConcernService::class,   // DEC-294
        // DEC-364: the Service Claim Data workbook
        'svc_claim_lines' => Records\Service\SvcClaimLineService::class,
        'svc_warranty_claims' => Records\Service\SvcWarrantyClaimService::class,
        'svc_fsc_claims' => Records\Service\SvcFscClaimService::class,
        'svc_claim_statuses' => Records\Service\SvcClaimStatusService::class,
        'svc_claim_rules' => Records\Service\SvcClaimRuleService::class,
        // DEC-296: the Concern Data workbook of the Sales page
        'sls_pre_concerns' => Records\Concern\PreSalesConcernService::class,
        'sls_post_concerns' => Records\Concern\PostSalesConcernService::class,
        'sls_itc_interactions' => Records\Concern\ItcInteractionService::class,
    ];

    /**
     * Every sheet layout, keyed by its registry sheet code (workbook order).
     *
     * @return array<string, array{workbook: string, tabs: list<string>, table: string, source: ?string, key: list<string>, mode: 'upsert'|'replace'|'append', blank_keys?: bool, range?: array{0: string, 1: string}, columns: array<string, array{0: string, 1: string, 2?: string}>}>
     */
    public static function all(): array
    {
        $funds = [
            'dealer_code' => ['Dealer Code', 'id:20'],
            'credit_segment' => ['Credit Segment', 'id:20'],
            'credit_segment_name' => ['Credit Segment Name', 'text:150'],
            'ledger_balance' => ['Ledger Balance', 'amount'],
            'credit_limit' => ['Credit Limit', 'amount'],
            'valid_to' => ['Valid To Date', 'date'],
            'temp_credit_limit' => ['Tempoary Credit limit', 'amount'],
            'temp_valid_to' => ['Valid To Date.1', 'date'],
            'resubmission_date' => ['Resubmission Date', 'date'],
        ];
        $outstanding = [
            'customer' => ['Customer', 'id:20'],
            'value' => ['Value', 'amount'],
            'ageing_bucket' => ['Count', 'text:30'],
        ];
        $livePvBev = [
            'dealer_code' => ['Customer', 'id:20'],
            'material' => ['Material', 'id:30'],
            'status' => ['Status', 'text:30'],
            'so_number' => ['Sales Doc.', 'id:30'],
            'material_group' => ['Matl Group', 'text:60'],
            'material_description' => ['Material Description', 'text:150'],
            'customer_reference' => ['Customer Reference', 'id:60'],
            'customer_reference_date' => ['CustRefDat', 'date'],
            'order_created_by' => ['Created By', 'text:60'],
            'mode' => ['MODE', 'text:30'],
            'order_qty' => ['Order Quantity', 'int'],
            'latest_confirmation_date' => ['Latest Confirmation Date', 'date'],
            'latest_fund_date' => ['Latest Fund Availability Date', 'date'],
        ];

        return [
            // ── MIS Report ───────────────────────────────────────────────────────────────────────────────────────
            'OEM_RULES_DEALER' => [
                'workbook' => self::MIS, 'tabs' => ['Rules'], 'table' => 'dealer_codes', 'source' => null,
                'key' => ['dealer_code'], 'mode' => 'upsert', 'range' => ['A', 'C'],
                'columns' => [
                    'dealer_code' => ['Dealer Code', 'id:20'],
                    'branch' => ['Branch', 'text:60'],
                    'channel' => ['Segment', 'text:20'],
                ],
            ],
            'OEM_RULES_SEGMENT' => [
                'workbook' => self::MIS, 'tabs' => ['Rules'], 'table' => 'credit_segments', 'source' => null,
                'key' => ['credit_segment'], 'mode' => 'upsert', 'range' => ['E', 'J'],
                'columns' => [
                    'credit_segment' => ['Credit Segment', 'id:20'],
                    'credit_segment_name' => ['Credit Segment Name', 'text:150'],
                    'category' => ['Category', 'text:60'],
                    'segment' => ['Segment', 'text:60'],
                    'model' => ['Model', 'text:100'],
                    'finance_head' => ['Finance Head', 'text:60'],
                ],
            ],
            'OEM_FUNDS_LMM' => ['workbook' => self::MIS, 'tabs' => ['Funds LMM'], 'table' => 'funds', 'source' => 'FUNDS_LMM',
                'key' => ['source', 'dealer_code', 'credit_segment'], 'mode' => 'replace', 'columns' => $funds],
            'OEM_FUNDS_AD' => ['workbook' => self::MIS, 'tabs' => ['Funds AD'], 'table' => 'funds', 'source' => 'FUNDS_AD',
                'key' => ['source', 'dealer_code', 'credit_segment'], 'mode' => 'replace', 'columns' => $funds],
            'OEM_FUNDS_BEV' => ['workbook' => self::MIS, 'tabs' => ['Funds BEV'], 'table' => 'funds', 'source' => 'FUNDS_BEV',
                'key' => ['source', 'dealer_code', 'credit_segment'], 'mode' => 'replace', 'columns' => $funds],
            'OEM_OS_SPARES_AD' => ['workbook' => self::MIS, 'tabs' => ['Spares OS AD'], 'table' => 'outstanding', 'source' => 'SPARES_OS_AD',
                'key' => ['source', 'customer', 'ageing_bucket'], 'mode' => 'replace', 'columns' => $outstanding],
            'OEM_OS_ACCESSORIES_AD' => ['workbook' => self::MIS, 'tabs' => ['Accessories OS AD'], 'table' => 'outstanding', 'source' => 'ACCESSORIES_OS_AD',
                'key' => ['source', 'customer', 'ageing_bucket'], 'mode' => 'replace', 'columns' => $outstanding],
            'OEM_LIVE_PV' => [
                'workbook' => self::MIS, 'tabs' => ['Live Orders PV', 'Live Order PV'], 'table' => 'live_orders', 'source' => 'LIVE_PV',
                'key' => ['source', 'so_number'], 'mode' => 'replace',
                'columns' => $livePvBev + [
                    'plant' => ['Plnt', 'id:20'],
                    'segment' => ['Segment', 'text:60'],
                    'bill_qty' => ['Bill Qty', 'int'],
                    'balance_qty' => ['Balance Quantity', 'int'],
                    'latest_promise_date' => ['Latest Customer Promise Date', 'date'],
                ],
            ],
            'OEM_LIVE_CV' => [
                'workbook' => self::MIS, 'tabs' => ['Live Orders CV', 'Live Order CV'], 'table' => 'live_orders', 'source' => 'LIVE_CV',
                'key' => ['source', 'so_number'], 'mode' => 'replace',
                'columns' => [
                    'order_date' => ['PO Date', 'date'],
                    'material' => ['Material', 'id:30'],
                    'sub_group' => ['Sub Group', 'text:100'],
                    'batch' => ['Batch', 'id:30'],
                    'dealer_code' => ['Dealer  code', 'id:20'],
                    'plant' => ['Plant', 'id:20'],
                    'so_number' => ['SO NO', 'id:30'],
                    'order_qty' => ['Order Qty', 'int'],
                    'bill_qty' => ['Billed Qty', 'int'],
                ],
            ],
            'OEM_LIVE_BEV' => [
                'workbook' => self::MIS, 'tabs' => ['Live Order BEV', 'Live Orders BEV'], 'table' => 'live_orders', 'source' => 'LIVE_BEV',
                'key' => ['source', 'so_number'], 'mode' => 'replace',
                'columns' => $livePvBev + [
                    'som_order' => ['SOM Order', 'id:30'],
                    'som_status' => ['SOM Status', 'text:30'],
                ],
            ],
            'OEM_LIVE_LMM' => [
                'workbook' => self::MIS, 'tabs' => ['Live Orders LMM', 'Live Order LMM'], 'table' => 'live_orders', 'source' => 'LIVE_LMM',
                'key' => ['source', 'so_number'], 'mode' => 'replace',
                'columns' => [
                    'dealer_code' => ['Customer Code', 'id:20'],
                    'cca' => ['CCA', 'id:20'],
                    'sub_group' => ['Sub Group', 'text:100'],
                    'material' => ['Material', 'id:30'],
                    'material_description' => ['Material Desc', 'text:150'],
                    'batch' => ['Batch', 'id:30'],
                    'material_group' => ['Group', 'text:60'],
                    'so_number' => ['SO NO', 'id:30'],
                    'order_date' => ['Created on', 'date'],
                    'balance_qty' => ['Pending Qty', 'int'],
                ],
            ],

            // ── Ret, Bill, Insu, RTO & Claims ────────────────────────────────────────────────────────────────────
            'OEM_RETAIL' => [
                'workbook' => self::DMS, 'tabs' => ['Retail'], 'table' => 'retail', 'source' => null,
                'key' => ['invoice_number'], 'mode' => 'upsert',
                'columns' => [
                    'invoice_number' => ['Invoice Number', 'id:30'],
                    'invoice_datetime' => ['Invoice Date and Time', 'datetime'],
                    'cancel_credit_note_no' => ['Invoice Cancel Credit Note No.', 'id:30'],
                    'cancel_credit_note_date' => ['Invoice Cancel Credit Note Date', 'date'],
                    'cancellation_datetime' => ['Invoice Cancellation Date and Time', 'datetime'],
                    'irn_generated_date' => ['IRN Generated Date', 'datetime'],
                    'irn_cancelled_date' => ['IRN Cancelled Date', 'datetime'],
                    'invoice_amount' => ['Invoice Amount', 'amount'],
                    'dealer_parent_code' => ['Dealer Parent Code', 'id:20'],
                    'dealer_parent_name' => ['Dealer Parent Name', 'text:150'],
                    'dealer_location_code' => ['Dealer Location Code', 'id:20'],
                    'dealer_location_name' => ['Dealer Location Name', 'text:100'],
                    'sc_code' => ['SC Code', 'id:30'],
                    'sc_name' => ['SC Name', 'text:150'],
                    'invoice_status' => ['Invoice Status', 'text:30'],
                    'delivery_note_date' => ['Delivery Note Date', 'date'],
                    'delivery_note_number' => ['Delivery Note Number', 'id:30'],
                    'oem_invoice_number' => ['OEM Invoice Number', 'id:30'],
                    'oem_invoice_date' => ['OEM Invoice Date', 'date'],
                    'oem_model_code' => ['OEM Model Code', 'id:30'],
                    'chassis_number' => ['Chassis Number', 'id:30'],
                    'vin' => ['Vehicle Identification Number', 'id:30'],
                    'engine_number' => ['Engine Number', 'id:30'],
                    'model_group' => ['Model Group', 'text:100'],
                    'model_description' => ['Model Description', 'text:150'],
                    'model_variant' => ['Model Variant', 'text:100'],
                    'seating' => ['Seating', 'seats'],   // DEC-267: "7SF" / "7 CC" = 7
                    'color' => ['Color', 'text:60'],
                    'demo_vehicle' => ['Demo Vehicle', 'text:10'],
                    'customer_type' => ['Customer Type', 'text:50'],
                    'corporate_type' => ['Corporate Type', 'text:50'],
                    'corporate_name' => ['Corporate Name', 'text:150'],
                    'corporate_code' => ['Corporate Code', 'id:30'],
                    'corporate_scheme_name' => ['Corporate Scheme Name', 'text:150'],
                    'total_corporate_discount' => ['Total Corporate Discount', 'amount'],
                    'customer_gstin' => ['Customer GSTIN No.', 'id:20'],
                    'customer_name' => ['Customer Name', 'text:150'],
                    'customer_id' => ['Customer ID', 'id:30'],
                    'customer_address' => ['Customer Address', 'text:500'],
                    'customer_city' => ['Customer City', 'text:100'],
                    'customer_tehsil' => ['Customer Tehsil', 'text:100'],
                    'customer_district' => ['Customer District', 'text:100'],
                    'pan_number' => ['PAN Number', 'pan'],
                    'financier' => ['Financier', 'text:150'],
                    'price_type' => ['Price Type', 'text:30'],
                    'selling_price' => ['Selling Price', 'amount'],
                    'dealer_discount' => ['Dealer Discount', 'amount'],
                    'oem_scheme_discount' => ['OEM Scheme Discount', 'amount'],
                    'cpc_csd_discount' => ['CPC/CSD/Parivartan Discount Amount', 'amount'],
                    'corporate_discount_amount' => ['Corporate Discount Amount', 'amount'],
                    'tcs_amount' => ['TCS Amount', 'amount'],
                    'cess_rate' => ['CESS Tax Rate', 'rate'],
                    'cess_amount' => ['CESS Tax Amount', 'amount'],
                    'gst_rate' => ['GST Tax Rate', 'rate'],
                    'gst_amount' => ['GST Tax Amount', 'amount'],
                    'cgst_rate' => ['CGST Tax Rate', 'rate'],
                    'cgst_amount' => ['CGST Tax Amount', 'amount'],
                    'sgst_rate' => ['SGST Tax Rate', 'rate'],
                    'sgst_amount' => ['SGST Tax Amount', 'amount'],
                    'igst_rate' => ['IGST Tax Rate', 'rate'],
                    'igst_amount' => ['IGST Tax Amount', 'amount'],
                    'ugst_rate' => ['UGST Tax Rate', 'rate'],
                    'ugst_amount' => ['UGST Tax Amount', 'amount'],
                    'epc_amount' => ['EPC Amount', 'amount'],
                    'sale_type' => ['Sale Type', 'text:50'],
                    'booking_number' => ['Booking No.', 'id:30'],
                    'booking_datetime' => ['Booking Date and Time', 'datetime'],
                    'exchange_indicator' => ['Exchange Indicator', 'text:20'],
                    'exchange_reg_number' => ['Exchange Vehicle Registration Number', 'id:30'],
                    'exchange_scheme_name' => ['Exchange Scheme Name', 'text:150'],
                    'exchange_make' => ['Exchange Make', 'text:100'],
                    'exchange_model' => ['Exchange Model', 'text:100'],
                    'exchange_discount_amount' => ['Exchange Discount Amount', 'amount'],
                    'mitra_type' => ['Mitra Type', 'text:50'],
                    'mitra_id' => ['Mitra Id', 'id:30'],
                    'mitra_name' => ['Mitra Name', 'text:150'],
                    'dealer_code' => ['Dealer Code', 'id:20'],
                    'material_code' => ['Material Code', 'id:30'],
                    'phone' => ['Phone No', 'id:50'],   // DEC-267: whatever comes, up to 50
                    'aadhaar' => ['Customer Aadhar No', 'aadhaar'],
                    'pin' => ['PIN', 'id:10'],
                    'fame_incentive' => ['Fame Demand Incentive', 'amount'],
                    'allotment_number' => ['Allotment No', 'id:30'],
                    'allotment_datetime' => ['Allotment Date and Time', 'datetime'],
                    'loyalty_discount_amount' => ['Loyalty Discount Amount', 'amount'],
                    'evaluation_id' => ['Evaluation ID', 'id:30'],
                    'evaluation_date' => ['Evaluation Date', 'date'],
                    'mile_id' => ['Mile ID', 'id:30'],
                    'welcome_discount_amount' => ['Welcome Discount Amnt', 'amount'],
                ],
            ],
            'OEM_BILLING' => [
                'workbook' => self::DMS, 'tabs' => ['Billing'], 'table' => 'purchase', 'source' => null,
                'key' => ['oem_invoice_no'], 'mode' => 'upsert',
                'columns' => [
                    'oem_invoice_no' => ['OEM Invoice No', 'id:30'],
                    'oem_invoice_date' => ['OEM Invoice Date', 'date'],
                    'dealer_code' => ['Dealer Code', 'id:20'],
                    'purchase_from' => ['Purchase From', 'text:100'],
                    'party_code' => ['Party Code', 'id:30'],
                    'party_name' => ['Party Name', 'text:150'],
                    'plant_code' => ['Plant Code', 'id:20'],
                    'plant_description' => ['Plant Description', 'text:100'],
                    'model_group' => ['Model Group', 'text:100'],
                    'model_variant' => ['Model Variant', 'text:100'],
                    'seating' => ['Seating', 'int'],
                    'color' => ['Color', 'text:60'],
                    'oem_model_code' => ['OEM Model Code', 'id:30'],
                    'model_description' => ['Model Description', 'text:150'],
                    'po_number' => ['PO Number', 'id:30'],
                    'so_number' => ['SO Number', 'id:30'],
                    'chassis_number' => ['Chassis Number', 'id:30'],
                    'engine_number' => ['Engine Number', 'id:30'],
                    'demo_vehicle' => ['Demo Vehicle', 'text:10'],
                    'key_number' => ['Key Number', 'id:20'],
                    'vehicle_status' => ['Vehicle Status', 'text:30'],
                    'logical_status' => ['Logical Status', 'text:30'],
                    'grn_number' => ['GRN Number', 'id:30'],
                    'grn_datetime' => ['GRN Date', 'datetime'],
                    'grn_received_date' => ['GRN Received Date', 'datetime'],
                    'net_dealer_price' => ['Net Dealer Price', 'amount'],
                    'freight_charge' => ['Freight Charge', 'amount'],
                    'cgst_amount' => ['Vehicle CGST@14.00%', 'amount'],
                    'cgst_rate' => ['CGST Rate', 'rate'],
                    'igst_amount' => ['IGST Amount', 'amount'],
                    'igst_rate' => ['IGST Rate', 'rate'],
                    'sgst_amount' => ['Vehicle SGST@14.00%', 'amount'],
                    'sgst_rate' => ['SGST Rate', 'rate'],
                    'cess_amount' => ['Compensation Cess Amount', 'amount'],
                    'cess_rate' => ['Compensation Cess Rate', 'rate'],
                    'igst28_amount' => ['Vehicle IGST@28.00%', 'amount'],
                    'total_invoice_amount' => ['Total Invoice amount', 'amount'],
                    'sap_gst_invoice_id' => ['SAP GST Invoice ID', 'id:30'],
                    'sap_gst_invoice_date' => ['SAP GST Invoice Date', 'date'],
                    'proposed_tds_amount' => ['Proposed TDS Amount', 'amount'],
                    'bill_type' => ['Bill Type', 'text:20'],
                ],
            ],
            // the existing stock table (DEC-265): its own column names; emptied and re-imported on every upload
            'OEM_STOCK' => [
                'workbook' => self::DMS, 'tabs' => ['Stock'], 'table' => 'stock', 'source' => null,
                'key' => ['chassis_no'], 'mode' => 'replace',
                'columns' => [
                    'dealer_location_code' => ['Dealer Location Code', 'id:20'],
                    'dealer_location_name' => ['Dealer Location Name', 'text:100'],
                    'vehicle_oem_code' => ['Model Code', 'id:20'],
                    'emission' => ['Emission', 'text:20'],
                    'oem_invoice_no' => ['OEM Invoice Number', 'id:25'],
                    'oem_invoice_date' => ['OEM Invoice Date', 'date'],
                    'net_price' => ['Net Dealer Price', 'amount'],
                    'charge_amount' => ['Charge Amount', 'amount'],
                    'chassis_no' => ['Chassis Number', 'id:25'],
                    'vin' => ['VIN', 'id:30'],
                    'so_number' => ['SO Number', 'id:25'],
                    'engine_no' => ['Engine Number', 'id:30'],
                    'key_no' => ['Key Number', 'id:20'],
                    'demo_vehicle' => ['Demo Vehicle', 'text:10'],
                    'v_status' => ['Vehicle Status', 'text:30'],
                    'age' => ['Ageing', 'int'],
                    'customer_name' => ['Customer Name', 'text:150'],
                    'stock_type' => ['Stock Type', 'text:30'],
                    'alot_id' => ['Allotment Id', 'id:15'],
                    'alot_date' => ['Allotment Date', 'datetime'],
                    'inv_id' => ['Invoice ID', 'id:15'],
                    'inv_date' => ['Invoice Date', 'date'],
                    'pdi_ro_id' => ['PDI RO ID', 'int'],
                    's_count' => ['Stock Transfer Count', 'int'],
                ],
            ],
            'OEM_CLAIM_EXCHANGE' => [
                'workbook' => self::CLAIMS, 'tabs' => ['Exchange Claims'], 'table' => 'claims', 'source' => 'EXCHANGE',
                'key' => ['source', 'claim_number'], 'mode' => 'upsert',
                'columns' => [
                    'dealer_code' => ['Dealer Code', 'id:20'],
                    'dealer_location' => ['Dealer Location', 'text:100'],
                    'claim_number' => ['Claim Number', 'id:30'],
                    'claim_date' => ['Claim Date', 'date'],
                    'chassis_number' => ['Chassis Number', 'id:30'],
                    'relationship' => ['Relationship', 'text:60'],
                    'dealer_scheme' => ['Dealer Scheme', 'text:150'],
                    'dealer_share_amount' => ['Dealer Share Amount', 'amount'],
                    'scheme_amount' => ['Scheme Amount', 'amount'],
                    'oem_claim_amount' => ['OEM Claim Amount', 'amount'],
                    'claim_amount' => ['Claim Amount', 'amount'],
                    'total_claim_amount' => ['Total Claim Amount', 'amount'],
                    'claim_status' => ['Claim Status', 'text:60'],
                    'credit_note_number' => ['Credit Note Number', 'id:30'],
                    'credit_note_date' => ['Credit Note Date', 'date'],
                    'credit_note_amount' => ['Credit Note Amount', 'amount'],
                    'manual_credit_note_number' => ['Manual Credit Note Number', 'id:30'],
                    'manual_credit_note_date' => ['Manual Credit Note Date', 'date'],
                    'manual_credit_note_amount' => ['Manual Credit Note Amount', 'amount'],
                    'debit_note_number' => ['Debit Note Number', 'id:30'],
                    'debit_note_date' => ['Debit Note Date', 'date'],
                    'debit_note_amount' => ['Debit Note Amount', 'amount'],
                    'manual_debit_note_number' => ['Manual Debit Note Number', 'id:30'],
                    'manual_debit_note_date' => ['Manual Debit Note Date', 'date'],
                    'manual_debit_note_amount' => ['Manual Debit Note Amount', 'amount'],
                    'co_status' => ['CO Approval Status', 'text:60'],
                    'zam_status' => ['ZAM Approval Status', 'text:60'],
                    'claim_empowerment_id' => ['Claim Empowerment ID', 'id:30'],
                    'claim_empowerment_date' => ['Claim Empowerment Created Date', 'date'],
                    'claim_empowerment_status' => ['Claim Empowerment Status', 'text:60'],
                    'trc_applicable' => ['TRC Applicable Ind', 'text:30'],
                    'trc_doc_id' => ['TRC Doc ID', 'id:30'],
                    'trc_doc_date' => ['TRC Doc Date', 'date'],
                    'trc_doc_status' => ['TRC Doc Status', 'text:60'],
                    'deviation_id' => ['Deviation ID', 'id:30'],
                    'deviation_date' => ['Dev Date', 'date'],
                ],
            ],
            'OEM_CLAIM_CORPORATE' => [
                'workbook' => self::CLAIMS, 'tabs' => ['Corporate Claims'], 'table' => 'claims', 'source' => 'CORPORATE',
                'key' => ['source', 'claim_number'], 'mode' => 'upsert',
                'columns' => [
                    'dealer_code' => ['Dealer Code', 'id:20'],
                    'claim_number' => ['Claim Number', 'id:30'],
                    'claim_date' => ['Claim Date', 'date'],
                    'claim_status' => ['Claim Status', 'text:60'],
                    'chassis_number' => ['Chassis Number', 'id:30'],
                    'corporate_name' => ['Corporate Name', 'text:150'],
                    'corporate_category' => ['Corporate Category', 'text:60'],
                    'dealer_share_amount' => ['Dealer Share Amount', 'amount'],
                    'oem_share_amount' => ['OEM Share Amount', 'amount'],
                    'total_amount' => ['Total Amount', 'amount'],
                    'total_corporate_claim_amount' => ['Total Corporate Claim Amount', 'amount'],
                    'ao_selected_scheme' => ['AO Selected Scheme', 'text:60'],
                    'ao_approved_amount' => ['AO Approved Amount', 'amount'],
                    'ao_approved_date' => ['AO Approved Date', 'date'],
                    'ao_status' => ['AO Status', 'text:60'],
                    'ao_remarks' => ['AO Remarks', 'text:500'],
                    'zo_status' => ['ZO Status', 'text:60'],
                    'zo_remarks' => ['ZO Remarks', 'text:500'],
                    'credit_note_number' => ['Credit Note Number', 'id:30'],
                    'credit_note_amount' => ['Credit Note Amount', 'amount'],
                    'credit_note_date' => ['Credit Note Date', 'date'],
                    'manual_credit_note_number' => ['Manual Credit Note Number', 'id:30'],
                    'manual_credit_note_amount' => ['Manual Credit Note Amount', 'amount'],
                    'manual_credit_note_date' => ['Manual Credit Note Date', 'date'],
                    'debit_note_number' => ['Debit Note Number', 'id:30'],
                    'debit_note_amount' => ['Debit Note Amount', 'amount'],
                    'debit_note_date' => ['Debit Note Date', 'date'],
                    'manual_debit_note_number' => ['Manual Debit Note Number', 'id:30'],
                    'manual_debit_note_amount' => ['Manual Debit Note Amount', 'amount'],
                    'manual_debit_note_date' => ['Manual Debit Note Date', 'date'],
                    'claim_empowerment_id' => ['Claim Empowerment ID', 'id:30'],
                    'claim_empowerment_date' => ['Claim Empowerment Created Date', 'date'],
                    'claim_empowerment_status' => ['Claim Empowerment Status', 'text:60'],
                ],
            ],
            'OEM_CLAIM_LOYALTY' => [
                'workbook' => self::CLAIMS, 'tabs' => ['Loyalty Claims'], 'table' => 'claims', 'source' => 'LOYALTY',
                'key' => ['source', 'claim_number'], 'mode' => 'upsert',
                'columns' => [
                    'dealer_code' => ['Dealer Code', 'id:20'],
                    'claim_number' => ['Claim Number', 'id:30'],
                    'claim_date' => ['Claim Date', 'date'],
                    'chassis_number' => ['Chassis Number', 'id:30'],
                    'relationship' => ['Relationship', 'text:60'],
                    'dealer_scheme' => ['Dealer Scheme', 'text:150'],
                    'dealer_share_amount' => ['Dealer Share Amount', 'amount'],
                    'scheme_amount' => ['Scheme Amount', 'amount'],
                    'oem_claim_amount' => ['Oem Claim Amount', 'amount'],
                    'claim_amount' => ['Claim Amount', 'amount'],
                    'total_claim_amount' => ['Total Claim Amount', 'amount'],
                    'claim_status' => ['Claim Status', 'text:60'],
                    'claim_remarks' => ['Claim Remarks', 'text:500'],
                    'sskm_status' => ['SSKM Approval Status', 'text:60'],
                    'sskm_remarks' => ['SSKM Remarks', 'text:500'],
                    'ao_status' => ['AO Approval Status', 'text:60'],
                    'ao_remarks' => ['AO Remarks', 'text:500'],
                    'zo_status' => ['ZO Approval Status', 'text:60'],
                    'zo_remarks' => ['ZO Remarks', 'text:500'],
                    'credit_note_number' => ['Credit Note Number', 'id:30'],
                    'credit_note_date' => ['Credit Note Date', 'date'],
                    'credit_note_amount' => ['Credit Note Amount', 'amount'],
                    'manual_credit_note_number' => ['Manual Credit Note Number', 'id:30'],
                    'manual_credit_note_date' => ['Manual Credit Note Date', 'date'],
                    'manual_credit_note_amount' => ['Manual Credit Note Amount', 'amount'],
                    'old_vehicle_reg_no' => ['Old Vehicle Reg No.', 'id:30'],
                    'debit_note_number' => ['Debit Note Number', 'id:30'],
                    'debit_note_date' => ['Debit Note Date', 'date'],
                    'debit_note_amount' => ['Debit Note Amount', 'amount'],
                    'manual_debit_note_number' => ['Manual Debit Note Number', 'id:30'],
                    'manual_debit_note_date' => ['Manual Debit Note Date', 'date'],
                    'manual_debit_note_amount' => ['Manual Debit Note Amount', 'amount'],
                    'claim_empowerment_id' => ['Claim Empowerment ID', 'id:30'],
                    'claim_empowerment_date' => ['Claim Empowerment Created Date', 'date'],
                    'claim_empowerment_status' => ['Claim Empowerment status', 'text:60'],
                ],
            ],
            'OEM_CLAIM_ORC' => [
                'workbook' => self::CLAIMS, 'tabs' => ['ORC Claims'], 'table' => 'claims', 'source' => 'ORC',
                'key' => ['source', 'claim_number'], 'mode' => 'upsert',
                'columns' => [
                    'mm_invoice_number' => ['M&M Invoice Number', 'id:30'],
                    'mm_invoice_date' => ['M&M Invoice Date', 'date'],
                    'claim_number' => ['Claim Number', 'id:30'],
                    'claim_date' => ['Claim Date', 'date'],
                    'claim_status' => ['Claim Status', 'text:60'],
                    'orc_claim_amount' => ['ORC Claim Amount', 'amount'],
                    'total_claim_amount' => ['Total Claim Amount', 'amount'],
                    'chassis_number' => ['Chassis Number', 'id:30'],
                    'cgst_rate' => ['CGST Rate', 'rate'],
                    'cgst_amount' => ['CGST Amount', 'amount'],
                    'sgst_rate' => ['SGST Rate', 'rate'],
                    'sgst_amount' => ['SGST Amount', 'amount'],
                    'igst_rate' => ['IGST Rate', 'rate'],
                    'igst_amount' => ['IGST Amount', 'amount'],
                    'total_tax_amount' => ['Total Tax Amount', 'amount'],
                    'credit_note_number' => ['Credit Note Number', 'id:30'],
                    'credit_note_date' => ['Credit Note Date', 'date'],
                    'credit_note_amount' => ['Credit Note Amount', 'amount'],
                    'debit_note_number' => ['Debit Note Number', 'id:30'],
                    'debit_note_date' => ['Debit Note Date', 'date'],
                    'debit_note_amount' => ['Debit Note Amount', 'amount'],
                    'tds_amount' => ['TDS', 'amount'],
                ],
            ],
            'OEM_CLAIM_ONLINE_GST' => [
                'workbook' => self::CLAIMS, 'tabs' => ['Online GST Claims'], 'table' => 'claims', 'source' => 'ONLINE_GST',
                'key' => ['source', 'claim_number'], 'mode' => 'upsert',
                'columns' => [
                    'claim_number' => ['Claim Number', 'id:30'],
                    'claim_date' => ['Claim Date', 'date'],
                    'regional_office' => ['Regional Office', 'text:100'],
                    'dealer_code' => ['Dealer Code', 'id:20'],
                    'claim_type' => ['Claim Type', 'text:60'],
                    'model_group' => ['Model Group', 'text:100'],
                    'fin_year' => ['Fin Year', 'text:10'],
                    'scheme_month' => ['Scheme Month', 'text:20'],
                    'scheme_number' => ['Scheme Number', 'id:60'],
                    'amount_per_vehicle' => ['Amount Per Vehicle', 'amount'],
                    'claim_amount' => ['Claim Amount', 'amount'],
                    'sgst_rate' => ['SGST Rate', 'rate'],
                    'sgst_amount' => ['SGST Amount', 'amount'],
                    'cgst_rate' => ['CGST Rate', 'rate'],
                    'cgst_amount' => ['CGST Amount', 'amount'],
                    'igst_rate' => ['IGST Rate', 'rate'],
                    'igst_amount' => ['IGST Amount', 'amount'],
                    'approved_claim_amount' => ['Approved Claim Amount', 'amount'],
                    'total_claim_amount' => ['Total Claim Amount', 'amount'],
                    'dealer_remarks' => ['Dealer Remarks', 'text:500'],
                    'co_status' => ['CO Status', 'text:60'],
                    'co_remarks' => ['CO Remarks', 'text:500'],
                    'co_approved_date' => ['CO Approved Date', 'date'],
                    'zam_status' => ['ZAM Status', 'text:60'],
                    'zam_remarks' => ['ZAM Remarks', 'text:500'],
                    'zam_approved_date' => ['ZAM Approved Date', 'date'],
                    'debit_note_number' => ['Debit Note Number', 'id:30'],
                    'debit_note_date' => ['Debit Note Date', 'date'],
                    'debit_note_amount' => ['Debit Amount', 'amount'],
                    'manual_debit_note_number' => ['Manual Debit Note Number', 'id:30'],
                    'manual_debit_note_date' => ['Manual Debit Note Date', 'date'],
                    'manual_debit_note_amount' => ['Manual Debit Note Amount', 'amount'],
                    'credit_note_number' => ['Credit Note Number', 'id:30'],
                    'credit_note_date' => ['Credit Note Date', 'date'],
                    'credit_note_amount' => ['Credit Note Amount', 'amount'],
                    'manual_credit_note_number' => ['Manual Credit Note Number', 'id:30'],
                    'manual_credit_note_date' => ['Manual Credit Note Date', 'date'],
                    'manual_credit_note_amount' => ['Manual Credit Note Amount', 'amount'],
                    'claim_status' => ['Claim Status', 'text:60'],
                    'irn_status' => ['IRN Status', 'text:60'],
                    'digital_signature_status' => ['Digital Signature Status', 'text:60'],
                    'chassis_number' => ['Chassis Number', 'id:30'],
                    'proposal_id' => ['Proposal ID', 'id:60'],
                    'dms_credit_note_number' => ['DMS credit note number', 'id:30'],
                    'dms_credit_note_date' => ['DMS credit note date', 'date'],
                    'dms_credit_note_amount' => ['DMS credit note amount', 'amount'],
                ],
            ],
            'OEM_CLAIM_CSD' => [
                'workbook' => self::CLAIMS, 'tabs' => ['CSD Claims'], 'table' => 'claims', 'source' => 'CSD',
                'key' => ['source', 'claim_number'], 'mode' => 'upsert',
                'columns' => [
                    'dealer_code' => ['Dealer Code', 'id:20'],
                    'dealer_location' => ['Dealer Location', 'text:100'],
                    'parent_code' => ['Parent Code', 'id:20'],
                    'claim_number' => ['Claim Number', 'id:30'],
                    'claim_date' => ['Claim Date', 'date'],
                    'claim_type' => ['Claim Type', 'text:60'],
                    'claim_status' => ['Claim Status', 'text:60'],
                    'irn_status' => ['IRN Status', 'text:60'],
                    'chassis_number' => ['Chassis Number', 'id:30'],
                    'csd_cpc_discount_amount' => ['CSD CPC Discount Amount', 'amount'],
                    'dealer_amount' => ['Dealer Amount', 'amount'],
                    'total_claim_amount' => ['Total Claim Amount', 'amount'],
                    'sgst_rate' => ['SGST Rate', 'rate'],
                    'sgst_amount' => ['SGST Amount', 'amount'],
                    'cgst_rate' => ['CGST Rate', 'rate'],
                    'cgst_amount' => ['CGST Amount', 'amount'],
                    'igst_rate' => ['IGST Rate', 'rate'],
                    'igst_amount' => ['IGST Amount', 'amount'],
                    'total_tax_amount' => ['Total Tax Amount', 'amount'],
                    'tds_amount' => ['TDS Amount', 'amount'],
                    'co_approved_amount' => ['CO Approved Amount', 'amount'],
                    'co_approved_date' => ['CO Approved Date', 'date'],
                    'co_approver_id' => ['CO Approver Id', 'id:60'],
                    'co_status' => ['CO Approved Status', 'text:60'],
                    'co_remarks' => ['CO Approved Remarks', 'text:500'],
                    'zam_approved_amount' => ['ZAM Approved Amount', 'amount'],
                    'zam_approved_date' => ['ZAM Approved Date', 'date'],
                    'zam_approver_id' => ['ZAM Approver Id', 'id:60'],
                    'zam_status' => ['ZAM Approved Status', 'text:60'],
                    'zam_remarks' => ['ZAM Approved Remarks', 'text:500'],
                    'rejected_debit_note_number' => ['Rejected Debit Note Number', 'id:30'],
                    'rejected_debit_note_date' => ['Rejected Debit Note Date', 'date'],
                    'rejected_debit_note_amount' => ['Rejected Debit Note Amount', 'amount'],
                    'manual_rejected_date' => ['Manual Rejected Date', 'date'],
                    'manual_claim_status' => ['Manual Claim status', 'text:60'],
                    'credit_note_number' => ['Credit Note Number', 'id:30'],
                    'credit_note_amount' => ['Credit Note Amount', 'amount'],
                    'credit_note_date' => ['Credit Note date', 'date'],
                    'debit_note_number' => ['Debit Note Number', 'id:30'],
                    'debit_note_amount' => ['Debit Note Amount', 'amount'],
                    'debit_note_date' => ['Debit Note Date', 'date'],
                ],
            ],

            // ── Service Data (Sarathi) — DEC-267; keys DEC-294 (owner 17-11): RO Open by Repair Order Number, PRO / WAO / WAC by RO ID
            // (the newest matching row is updated); RO Billed, PRR, Lab, PIR and Concerns add every row (FS Claim removed — DEC-296) ─────
            'OEM_SVC_RO_OPEN' => [
                'workbook' => self::SVC, 'tabs' => ['RO Open'], 'table' => 'svc_ro_open', 'source' => null,
                'key' => ['ro_number'], 'mode' => 'upsert',
                'columns' => [
                    'dealer_location' => ['Dealer Location', 'text:100'],
                    'dms_location_code' => ['Location Code', 'id:20'],
                    'dealer_code' => ['Dealer Code', 'id:20'],
                    'ro_number' => ['Repair Order Number', 'id:30'],
                    'ro_date' => ['RO Date', 'date'],
                    'ro_closed_date' => ['RO Closed Date', 'date'],
                    'ro_source' => ['RO Source', 'text:50'],
                    'service_category' => ['ServiceCategory PicklistValue', 'text:60'],
                    'service_type' => ['ServiceType PicklistValue', 'text:60'],
                    'registration_number' => ['Registration Number', 'id:30'],
                    'chassis_number' => ['Chassis Number', 'id:30'],
                    'model_name' => ['Name', 'text:100'],
                    'customer_name' => ['Customer Name', 'text:150'],
                    'customer_type' => ['Customer Type', 'text:50'],
                    'service_advisor' => ['RO Service Advisor', 'text:100'],
                    'odometer_reading' => ['Odometer Reading', 'int'],
                    'status' => ['Status', 'text:30'],
                    'warranty_start_date' => ['Asset.Original Warranty Start Date', 'date'],
                    'wap_indicator' => ['WAP Indicator', 'text:20'],
                    'vehicle_hold_reason' => ['Vehicle Hold Reason', 'text:150'],
                    'carryover_reason' => ['Carryover Reason', 'text:150'],
                    'carryover_remarks' => ['Carryover Remarks', 'text:500'],
                    'revisit' => ['Revisit', 'text:10'],
                    'repeat_ro_indicator' => ['Repeat RO Indicator', 'text:10'],
                    'repeat_reason' => ['Repeat Reason', 'text:255'],
                ],
            ],
            'OEM_SVC_LABOUR' => [
                'workbook' => self::SVC, 'tabs' => ['Labour', 'Lab'], 'table' => 'svc_labour', 'source' => null,
                'key' => [], 'mode' => 'append',
                'columns' => [
                    'ro_number' => ['Repair Order Number', 'id:30'],
                    'ro_status' => ['RO Status', 'text:30'],   // DEC-351
                    'bill_date' => ['Bill Date', 'date'],   // DEC-294 (owner 17-11): the Lab cut-off date
                    'fqc_name' => ['FQC Name', 'text:100'],
                    'labour_group' => ['Labour Group', 'id:30'],
                    'labour_code' => ['Labour Code', 'id:30'],
                    'labour_group_description' => ['Labour Group Description', 'text:150'],
                    'labour_description' => ['Labour Description', 'text:255'],
                    'verbatim_name' => ['Verbatim Name', 'text:255'],   // DEC-347
                    'standard_hours' => ['Standard Hours', 'qty'],      // DEC-347
                    'billable_type' => ['Billable Type', 'text:50'],
                    'first_technician' => ['First Technician', 'text:100'],
                    'last_technician' => ['Last Techician', 'text:100'],
                    'amount_without_tax' => ['Amount without Tax', 'amount'],
                    'discount_amount' => ['Discount Amt', 'amount'],
                    'total_amount' => ['Total Amount', 'amount'],
                ],
            ],
            'OEM_SVC_RO_BILLED' => [
                'workbook' => self::SVC, 'tabs' => ['RO Billed'], 'table' => 'svc_bills', 'source' => null,
                'key' => [], 'mode' => 'append',
                'columns' => [
                    'bill_no' => ['Bill No.', 'id:30'],
                    // DEC-348 (owner 04-12): the 28-11 Sarathi titles; the older titles stay registry aliases (migration
                    // 2026_12_04_110000), so earlier files still import
                    'bill_status' => ['Status', 'text:30'],                      // was "Bill Status"
                    'bill_type' => ['Bill Type', 'text:30'],
                    'invoice_type' => ['Invoice Type', 'text:60'],               // DEC-348
                    'bill_date' => ['Bill Date', 'datetime'],
                    'ro_number' => ['Repair Order Number', 'id:30'],             // was "RO Number"
                    'credit_note_number' => ['Credit Note Number', 'id:30'],
                    'credit_note_date' => ['Credit Note Date', 'date'],
                    'sa_name' => ['RO Service Advisor', 'text:100'],             // was "SA Name"
                    'customer_name' => ['Customer Name', 'text:150'],
                    // DEC-294 (owner 17-11): the totals highlighted in the 14-11 file; DEC-348: "… Total Amount" titles
                    'mfg_parts_total' => ['Mfg Parts Total', 'amount'],
                    'local_parts_total' => ['Local Parts Total Amount', 'amount'],
                    'oil_consumables_total' => ['Oil and Consumable Total Amount', 'amount'],
                    'maxi_care_total' => ['Maxicare Total Amount', 'amount'],
                    'mfg_accessories_total' => ['Mfg Accessories Total Amount', 'amount'],
                    'local_accessories_total' => ['Local Accessories Total Amount', 'amount'],
                    'maximile_total' => ['Maximile Total Amount', 'amount'],
                    // DEC-348: one labour total; Inhouse / Out Labour Total are no longer in the file (stored rows keep them)
                    'labour_total' => ['Labour Total Amount', 'amount'],
                    'total_tax_amount' => ['Total Tax Amount', 'amount'],             // DEC-351
                    'total_amount' => ['Total Amount (Without Tax)', 'amount'],  // was "Total Amount"
                    'round_off_amount' => ['Round Off Amount', 'amount'],             // DEC-351
                    'bill_amount' => ['Bill Amount', 'amount'],
                    'bill_created_by' => ['Bill Created By', 'text:100'],
                    'bill_cancelled_by' => ['Bill Cancelled By', 'text:100'],
                    'cancelled_date' => ['Cancelled Date', 'date'],
                    'rsa_expiry_date' => ['RSA Expiry date', 'date'],            // DEC-348
                    'shield_expiry_date' => ['Shield Expiry date', 'date'],      // DEC-348
                ],
            ],
            'OEM_SVC_PIR' => [
                'workbook' => self::SVC, 'tabs' => ['Parts Issued', 'PIR'], 'table' => 'svc_part_issues', 'source' => null,
                'key' => [], 'mode' => 'append',
                'columns' => [
                    'pr_created_date' => ['PR Created Date', 'date'],
                    'dealer_location_name' => ['Dealer Location Name', 'text:100'],
                    'dealer_location_code' => ['Dealer Location Code', 'id:20'],
                    'record_type_name' => ['Record Type Name', 'text:60'],
                    'store' => ['Store', 'text:100'],
                    'ro_status' => ['RO Status', 'text:30'],
                    'ro_number' => ['Repair Order Number', 'id:30'],
                    'part_number' => ['Part Number', 'id:40'],
                    'part_description' => ['Part Description', 'text:255'],
                    'part_category' => ['PartCategory', 'text:60'],
                    'part_product_division' => ['PartProductDivision', 'text:100'],
                    'quantity_requested' => ['Quantity Requested', 'qty'],
                    'quantity_issued' => ['Quantity Issued', 'qty'],
                    'quantity_returned' => ['Quantity Returned', 'qty'],                    // DEC-348
                    'mrp' => ['MRP', 'amount'],                                             // DEC-348
                    'ndp' => ['NDP', 'amount'],                                             // DEC-348
                    'discount_amount' => ['Discount Amount', 'amount'],
                    'total_price' => ['Total Price', 'amount'],
                    'gndp_price' => ['GNDP Price', 'amount'],
                    'landed_cost' => ['Landed Cost', 'amount'],
                    'billable_type' => ['Billable Type', 'text:50'],
                    'ro_line_amount' => ['Repair Order Line item Amount', 'amount'],       // DEC-348
                    'ro_line_tax' => ['Repair Order Line item Tax', 'amount'],             // DEC-348
                ],
            ],
            'OEM_SVC_PRR' => [
                'workbook' => self::SVC, 'tabs' => ['Parts Returned', 'PRR'], 'table' => 'svc_part_returns', 'source' => null,
                'key' => [], 'mode' => 'append',
                'columns' => [
                    'return_invoice_date' => ['Return Invoice Date', 'date'],
                    'dealer_location_name' => ['Dealer Location Name', 'text:100'],
                    'ro_number' => ['Repair Order Number', 'id:30'],
                    'part_category' => ['Part Category', 'text:60'],
                    'product_description' => ['Product Description', 'text:255'],
                    'part_number' => ['Part Number', 'id:40'],
                    'order_number' => ['Order Number', 'id:30'],
                    'total_return_quantity' => ['Total Return Quantity', 'qty'],
                ],
            ],
            // PRO: SAP No / TAR No / SO Date / Part Invoice Date may hold several values in one cell — kept as text
            'OEM_SVC_PRO' => [
                'workbook' => self::SVC, 'tabs' => ['Pending RO', 'PRO'], 'table' => 'svc_pending_ros', 'source' => null,
                'key' => ['ro_number'], 'mode' => 'upsert',
                'columns' => [
                    'ro_number' => ['RO ID', 'id:30'],
                    'ro_status' => ['RO status', 'text:30'],
                    'days' => ['Days', 'int'],
                    'pendency_reason' => ['PENDNCY_RESN_DESC', 'text:255'],
                    'pendency_remarks' => ['PENDNCY_RESN_REMRK', 'text:500'],
                    'sap_no' => ['SAP No', 'text:255'],
                    'tar_no' => ['TAR No', 'text:255'],
                    'so_date' => ['SO Date', 'text:255'],
                    'part_invoice_date' => ['Part Invoice Date', 'text:255'],
                ],
            ],
            // DEC-349 (owner 04-12): the 28-11 Sarathi file's FSC AMT MATRIX, Udo Free Service Claim and Compensation claim
            // (the four "… Report" sheets are not imported). The matrix is replaced on every upload; the two claim sheets
            // are matched on ClaimNo / RO No.
            'OEM_SVC_FSC_MATRIX' => [
                'workbook' => self::SVC, 'tabs' => ['FSC AMT MATRIX'], 'table' => 'svc_fsc_matrix', 'source' => null,
                'key' => [], 'mode' => 'replace',
                'columns' => [
                    'model' => ['Model', 'text:100'],
                    'pdi_amount' => ['PDI Amt', 'amount'],
                    'first_free_service' => ['1ST FREE SERVICE', 'amount'],
                    'second_free_service' => ['2ND FREE SERVICE', 'amount'],
                    'third_free_service' => ['3RD FREE SERVICE', 'amount'],
                ],
            ],
            'OEM_SVC_UDO_CLAIMS' => [
                'workbook' => self::SVC, 'tabs' => ['Udo Free Service Claim'], 'table' => 'svc_udo_claims', 'source' => null,
                'key' => ['claim_no'], 'mode' => 'upsert',
                'columns' => [
                    'claim_no' => ['ClaimNo', 'id:30'],
                    'claim_date' => ['Claim Dt', 'date'],
                    'claim_status' => ['Claim Status', 'text:30'],
                    'ro_number' => ['ROID', 'id:30'],
                    'model' => ['Model', 'text:60'],
                    'credit_note_no' => ['Credit Note No', 'id:30'],
                    'credit_note_date' => ['Credit Note Dt', 'date'],
                    'credit_amount' => ['Credit Amount', 'amount'],
                    'part_base' => ['Part Base', 'amount'],
                    'part_gst' => ['Part GST', 'amount'],
                    'part_total' => ['Part Total', 'amount'],
                    'labour_base' => ['Lab Base', 'amount'],
                    'labour_gst' => ['Lab GST', 'amount'],
                    'labour_total' => ['Lab Total', 'amount'],
                    'claim_amount' => ['Clm Amt.', 'amount'],
                ],
            ],
            'OEM_SVC_COMPENSATION' => [
                'workbook' => self::SVC, 'tabs' => ['Compensation claim'], 'table' => 'svc_compensation_claims', 'source' => null,
                'key' => ['ro_number'], 'mode' => 'upsert',
                'columns' => [
                    'serial_no' => ['S.N.', 'int'],
                    'ro_number' => ['RO No.', 'id:30'],
                    'days' => ['DAYS', 'int'],
                    'rtgs_utr_no' => ['RTGS (UTR) No.', 'id:40'],
                    'rtgs_date' => ['RTGS Dt.', 'date'],
                    'rtgs_amount' => ['RTGS Amt.', 'amount'],
                    'gst' => ['GST', 'amount'],
                    'ccm_approval_mail' => ['CCM Approval Mail', 'text:20'],
                    'neft_rtgs_copy' => ['NEFT/RTGS copy', 'text:20'],
                    'claim_amount' => ['Claim Amt.', 'amount'],
                    'request_no' => ['Req.No.', 'id:30'],
                    'request_date' => ['Req.Dt.', 'date'],
                    'request_month' => ['Req.Mon', 'text:40'],
                    'ccm_date' => ['CCM', 'date'],
                    'rccm_date' => ['RCCM', 'date'],
                    'zh_date' => ['ZH', 'date'],
                    'credit_note_no' => ['Cr. No.', 'id:30'],
                    'credit_note_date' => ['Cr. Date', 'date'],
                    'credit_amount' => ['Cr. Amt.', 'amount'],
                    'credit_month' => ['CR. Mon', 'text:60'],
                    'tds' => ['TDS(2%)', 'amount'],
                    'neft_rtgs_copy_attachment' => ['NEFT/RTGS copy Attachment', 'text:255'],
                    'remarks' => ['REMARKS', 'note'],
                ],
            ],
            'OEM_SVC_WAO' => [
                'workbook' => self::SVC_CONCERN, 'tabs' => ['WAO'], 'table' => 'svc_wap_feedback', 'source' => 'WAO',
                'key' => ['source', 'ro_number'], 'mode' => 'upsert',
                // DEC-294 (owner 17-11): only DATE, RO ID and the counts are imported
                'columns' => [
                    'feedback_date' => ['DATE', 'date'],
                    'ro_number' => ['RO ID', 'id:30'],
                    'opening_happy' => ['After RO Opening-Happy', 'int'],
                    'opening_unhappy' => ['After RO Opening-Unhappy', 'int'],
                    'opening_no_response' => ['After RO Opening-No Response', 'int'],
                    'assistance_unhappy' => ['Assistance to Unhappy Customer-Yes', 'int'],
                ],
            ],
            'OEM_SVC_WAC' => [
                'workbook' => self::SVC_CONCERN, 'tabs' => ['WAC'], 'table' => 'svc_wap_feedback', 'source' => 'WAC',
                'key' => ['source', 'ro_number'], 'mode' => 'upsert',
                // DEC-294 (owner 17-11): only DATE, RO ID and the counts are imported
                'columns' => [
                    'feedback_date' => ['DATE', 'date'],
                    'ro_number' => ['RO ID', 'id:30'],
                    'closing_satisfied' => ['After RO Closing-Satisfied', 'int'],
                    'closing_dissatisfied' => ['After RO Closing-Dissatisfied', 'int'],
                    'closing_no_response' => ['After RO Closing-No Response', 'int'],
                    'assistance_dissatisfied' => ['Assistance to Dissatisfied Customers-Yes', 'int'],
                ],
            ],
            // DEC-294 (owner 17-11): the customer concerns from Sarathi — the 26 highlighted columns
            'OEM_SVC_CONCERNS' => [
                'workbook' => self::SVC_CONCERN, 'tabs' => ['Concerns'], 'table' => 'svc_concerns', 'source' => null,
                // DEC-300 (owner 21-11): a row is the same concern only when all nine match — updated, else a new row
                'key' => ['category', 'sub_category', 'concern_description', 'voice_of_customer', 'cause', 'dealer_action_taken',
                    'repair_order', 'binning_record_type', 'dms_case_no'], 'mode' => 'upsert', 'blank_keys' => true,
                'columns' => [
                    'case_record_type' => ['Case RecordType', 'text:60'],
                    'binning_record_type' => ['Binning Record Type', 'text:60'],
                    'dms_case_no' => ['DMS Case No.', 'id:30'],
                    'cccf_code' => ['CCCF Code', 'id:30'],   // DEC-349: the RO Wise Detail Screen's CCCF No.
                    'ccrm_remark' => ['CCRM Remark / Concern Description', 'note'],   // free text of any length
                    'dealer_location' => ['Dealer Location', 'text:100'],
                    'dealer_location_code' => ['Dealer Location Code', 'id:20'],
                    'concern_source' => ['Concern Source', 'text:60'],
                    'status' => ['Status', 'text:30'],
                    'satisfaction_status' => ['Satisfaction Status', 'text:60'],
                    'opened_at' => ['Date/Time Opened', 'datetime'],
                    'assigned_at' => ['Assigned Date', 'datetime'],
                    'l1lc_at' => ['L1LC Date', 'datetime'],
                    'closed_at' => ['Date/Time Closed', 'datetime'],
                    'assignment_tat_hours' => ['Assignment TAT (Hours)', 'qty'],
                    'closure_tat_days' => ['Closure TAT (Days)', 'qty'],
                    'l1lc_tat_hours' => ['L1LC TAT (Hours)', 'qty'],
                    'repair_order' => ['Repair Order', 'id:30'],
                    'ro_number' => ['Repair Order: Repair Order Number', 'id:30'],   // DEC-304: the RO looked up with "Repair Order"
                    'repair_order_owner' => ['Repair Order Owner', 'text:150'],   // DEC-323: → the Service Advisor when the name matches
                    'category' => ['Category', 'text:100'],
                    'sub_category' => ['Sub-category', 'text:100'],
                    'concern_description' => ['Concern Description', 'text:255'],
                    'voice_of_customer' => ['Voice of Customer', 'note'],
                    'cause' => ['Cause', 'text:255'],
                    'dealer_action_taken' => ['Dealer Action Taken', 'note'],
                    'product_name' => ['Product Name', 'text:100'],
                    'segment_code' => ['Segment Code', 'text:60'],
                    'registration_number' => ['Vehicle Registration Number', 'id:30'],
                    // DEC-300: shown on Service → Concern (Customer Name, Service Type, Bill No., Bill Date)
                    'vehicle_user_name' => ['Vehicle User Name', 'note'],   // a link in the file; the name is kept (SvcConcernService)
                    'ro_service_type' => ['Repair Order: Service Type', 'text:60'],
                    'ro_invoice_no' => ['Repair Order: Invoice No', 'text:255'],
                    'ro_invoice_date' => ['Repair Order: Invoice Date', 'datetime'],
                ],
            ],

            // ── Service Claim Data — DEC-364 (owner 08-12): the highlighted columns of the four Sarathi claim reports, plus
            // each report's Location Code (owner 08-12, for the data scope) and the FSC report's Repair Order Number (its
            // key); a row is matched on its key and updated, else added; the Index claim rules are replaced on every import
            'OEM_SVC_CLAIM_LINES' => [
                'workbook' => self::SVC_CLAIMS, 'tabs' => ['Claimed Unclaimed Report', 'Claimed Unclaimed'], 'table' => 'svc_claim_lines', 'source' => null,
                'key' => ['ro_number', 'product_code'], 'mode' => 'upsert',
                'columns' => [
                    'dealer_location' => ['Dealer Location', 'text:100'],
                    'dealer_location_code' => ['Dealer Location Code', 'id:20'],
                    'ro_date' => ['RO Date', 'date'],
                    'ro_number' => ['Repair Order Number', 'id:30'],
                    'ro_closed_date' => ['RO Closed Date', 'date'],
                    'ro_bill_date' => ['RO Bill Date', 'date'],
                    'service_category' => ['Service Category', 'text:60'],
                    'service_type' => ['Service Type', 'text:60'],
                    'registration_number' => ['Registration Number', 'id:30'],
                    'chassis_number' => ['Chassis Number', 'id:30'],
                    'sales_segment_code' => ['Sales Segment Code', 'text:30'],
                    'vehicle_name' => ['Vehicle Name', 'text:100'],
                    'customer_name' => ['Customer Name', 'text:150'],
                    'customer_type' => ['Customer Type', 'text:30'],
                    'service_advisor' => ['RO Service Advisor', 'text:100'],
                    'odometer_reading' => ['Odometer Reading', 'int'],
                    'ro_status' => ['Status', 'text:30'],
                    'part_or_labour' => ['Warranty Parts/Labours', 'text:20'],
                    'product_name' => ['Product Name', 'text:150'],
                    'product_code' => ['Product Code', 'id:40'],
                    'quantity' => ['Quantity', 'qty'],
                    'billable_type' => ['Billable Type', 'text:30'],
                    'verbatim_name' => ['RO Verbatim Name', 'text:100'],
                    'service_action_attended' => ['Service Action Attended', 'text:10'],
                    'claim_indicator' => ['Claim Indicator', 'text:10'],
                    'part_labour_amount' => ['Part/Labour Amount', 'amount'],
                    'claim_amount' => ['Claim Amount', 'amount'],
                    'claim_status' => ['Claim Status', 'text:60'],
                    'claim_name' => ['Claim Name', 'id:40'],
                ],
            ],
            'OEM_SVC_WARRANTY_CLAIMS' => [
                'workbook' => self::SVC_CLAIMS, 'tabs' => ['Warranty Claim Detailed Report', 'Warranty Claim Detailed'], 'table' => 'svc_warranty_claims', 'source' => null,
                'key' => ['invoice_number', 'part_labour_code'], 'mode' => 'upsert',
                'columns' => [
                    'dealer_code' => ['Dealer Code', 'id:20'],
                    'dealer_location_code' => ['Location Code', 'id:20'],   // not highlighted — the data scope (owner 08-12)
                    'dealer_location' => ['Dealer Location', 'text:100'],   // not highlighted — the data scope (owner 08-12)
                    'ro_number' => ['RO Number', 'id:30'],
                    'invoice_number' => ['Invoice Number', 'id:30'],
                    'claim_date' => ['Claim Date', 'date'],
                    'preapproval_request_number' => ['PreApproval Request Number', 'id:30'],
                    'preapproval_number' => ['PreApproval Number', 'id:40'],
                    'ack_number' => ['Ack. Number', 'id:30'],
                    'ack_date' => ['Ack. Date', 'date'],
                    'status' => ['Status', 'text:40'],
                    'claim_type' => ['ClaimType', 'text:40'],
                    'claim_sub_type' => ['Claim SubType', 'text:40'],
                    'part_labour_code' => ['Part/Labour Code', 'id:40'],
                    'part_description' => ['Part Description', 'text:150'],
                    'quantity' => ['Qty/Labour Hrs', 'qty'],
                    'rate' => ['Part/Labour Rate', 'amount'],
                    'part_tax_amount' => ['Part Tax Amt', 'amount'],
                    'part_sgst_amount' => ['Part SGST Amount', 'amount'],
                    'part_cgst_amount' => ['Part CGST Amount', 'amount'],
                    'part_igst_amount' => ['Part IGST Amount', 'amount'],
                    'part_amount' => ['Part Amount', 'amount'],
                    'labour_amount' => ['Labour Amount', 'amount'],
                    'standard_hours' => ['Standard Hours (Labour)', 'qty'],
                    'labour_assessable_value' => ['Labour Accessible value', 'amount'],
                    'labour_cgst_amount' => ['Labour CGST Amount', 'amount'],
                    'labour_sgst_amount' => ['Labour SGST Amount', 'amount'],
                    'labour_igst_amount' => ['Labour IGST Amount Formula', 'amount'],
                    'tax_amount' => ['Tax Amount', 'amount'],
                    'total_amount' => ['Total Amount', 'amount'],
                    'rejection_reason' => ['Claim Rejection Reason', 'text:255'],
                    'credit_note_amount' => ['Credit Note Amount', 'amount'],
                    'credit_note_number' => ['Credit Note Number', 'id:30'],
                    'credit_note_date' => ['Credit Note Date', 'date'],
                    'debit_note_amount' => ['Debit Note Amount', 'amount'],
                    'debit_note_number' => ['Debit Note Number', 'id:30'],
                    'debit_note_date' => ['Debit Note Date', 'date'],
                ],
            ],
            'OEM_SVC_FSC_CLAIMS' => [
                'workbook' => self::SVC_CLAIMS, 'tabs' => ['FSC Claim Status Report', 'FSC Claim Status'], 'table' => 'svc_fsc_claims', 'source' => null,
                'key' => ['ro_number'], 'mode' => 'upsert',
                'columns' => [
                    'claim_number' => ['Claim Number', 'id:30'],
                    'status' => ['Status', 'text:40'],
                    'claim_amount' => ['Claim Amount', 'amount'],
                    'dealer_location_code' => ['Location Code', 'id:20'],   // not highlighted — the data scope (owner 08-12)
                    'claim_date' => ['Claim Date', 'date'],
                    'ro_number' => ['Repair Order Number', 'id:30'],   // not highlighted — the key
                    'ro_intake_date' => ['RO Intake Date', 'date'],
                    'ro_closed_date' => ['RO Closed Date', 'date'],
                    'sgst_rate' => ['SGST Charge Rate', 'rate'],
                    'sgst_amount' => ['SGST Charge Amount', 'amount'],
                    'cgst_rate' => ['CGST Charge Rate', 'rate'],
                    'cgst_amount' => ['CGST Charge Amount', 'amount'],
                    'igst_rate' => ['IGST Charge Rate', 'rate'],
                    'igst_amount' => ['IGST Charge Amount', 'amount'],
                    'tax_amount' => ['Tax Amount', 'amount'],
                    'credit_note_number' => ['Credit Note No.', 'id:30'],
                    'credit_note_date' => ['Credit Note date', 'date'],
                    'credited_amount' => ['Credited Amount', 'amount'],
                    'debit_note_number' => ['Debit Note No', 'id:30'],
                    'debit_date' => ['Debit Date', 'date'],
                    'debited_amount' => ['Debited Amount', 'amount'],
                    'mfg_ack_date' => ['Mfg. Ack. Date', 'date'],
                    'party_type' => ['Party Type', 'text:100'],
                ],
            ],
            'OEM_SVC_CLAIM_STATUS' => [
                'workbook' => self::SVC_CLAIMS, 'tabs' => ['Claim Status Report', 'Claim Status'], 'table' => 'svc_claim_statuses', 'source' => null,
                'key' => ['claim_number'], 'mode' => 'upsert',
                'columns' => [
                    'claim_number' => ['Claim Number/Tax Invoice Number', 'id:30'],
                    'claim_status' => ['Claim Status', 'text:60'],
                    'claim_amount' => ['Claim Amount', 'amount'],
                    'dealer_location_code' => ['Location Code', 'id:20'],   // not highlighted — the data scope (owner 08-12)
                    'record_type' => ['Record Type Name', 'text:60'],
                    'claim_type' => ['Claim/PreApproval Type', 'text:60'],
                    'rejection_reason' => ['Claim/Rejection Reason', 'text:255'],
                    'rejection_description' => ['Rejection Description', 'text:255'],
                    'rejection_code' => ['Rejection Code', 'text:60'],
                    'ro_number' => ['RO Number', 'id:30'],
                    'mfg_ack_number' => ['Manufacture Ack Number', 'id:30'],
                    'tds_amount' => ['TDS Amount', 'amount'],
                    'approval_amount' => ['Approval Amount', 'amount'],
                    'total_without_tax' => ['Total Price Without Tax', 'amount'],
                ],
            ],
            // owner 08-12: the Index sheet = which claim items a Service Category + Billable Type + Claim Type + Model may claim
            'OEM_SVC_CLAIM_RULES' => [
                'workbook' => self::SVC_CLAIMS, 'tabs' => ['Index', 'Claim Rules'], 'table' => 'svc_claim_rules', 'source' => null,
                'key' => [], 'mode' => 'replace',
                'columns' => [
                    'service_category' => ['Service Category', 'text:60'],
                    'billable_type' => ['Billable Type', 'text:60'],
                    'claim_type' => ['Claim Type', 'text:60'],
                    'model' => ['MODEL', 'text:60'],
                    'sb_combination' => ['SB Combination', 'text:10'],
                    'sbc_combination' => ['SBC Combination', 'text:10'],
                    'warranty_part' => ['Warranty Part', 'text:10'],
                    'warranty_labour' => ['Warranty Labour', 'text:10'],
                    'pdi_labour' => ['PDI Labour', 'text:10'],
                    'fs_labour' => ['Free Service Labour', 'text:10'],
                    'fs_consumable_part' => ['Free Service Consumable Part', 'text:10'],
                    'fs_consumable_labour' => ['Free Service Consumable Labour', 'text:10'],
                    'sd_part' => ['S&D Part', 'text:10'],
                    'sd_labour' => ['S&D Labour', 'text:10'],
                    'amc_part' => ['AMC Part', 'text:10'],
                    'amc_labour' => ['AMC Labour', 'text:10'],
                    'ao_capitalize' => ['AO Capitalize', 'text:10'],
                    'compensation' => ['Compensation', 'text:10'],
                ],
            ],

            // ── Concern Data (Sales page) — DEC-296 (owner 19-11); DEC-298 (owner 20-11): exactly the yellow columns of the
            // owner's header lists (the orange ones are filled on Sales → Concern, never imported); a row is matched on its
            // CCCF No / Interaction ID and updated, else added; location from Location / Location Name; the repeating
            // columns also store their keyword code (`SvcRecordService::keywordColumns()`, DEC-304)
            'OEM_CONCERN_PRE_SALES' => [
                'workbook' => self::CONCERN, 'tabs' => ['Pre Sales'], 'table' => 'sls_pre_concerns', 'source' => null,
                'key' => ['cccf_number'], 'mode' => 'upsert',
                'columns' => [
                    'location_name' => ['Location', 'text:100'],
                    'cccf_number' => ['CCCF No.', 'id:30'],
                    'cccf_date' => ['CCCF Date', 'date'],
                    'reopen_date' => ['Re Open Date', 'date'],
                    'reopen_remarks' => ['Re Open Remarks', 'note'],
                    'model_group' => ['Model Group', 'text:100'],
                    'customer_name' => ['Customer Name', 'text:150'],
                    'mobile' => ['Mobile No.', 'id:20'],
                    'ccrm_remarks' => ['CCRM Remarks', 'note'],
                    'concern_description' => ['Concrn Desc.', 'note'],
                    'concern_status' => ['Concrn Status', 'text:60'],   // owner 20-11: the list's "Concern Status"
                    'closed_on' => ['Closed On', 'date'],
                    'category' => ['Category (1st Level)', 'text:100'],
                    'sub_category' => ['Sub-Cat (2nd Level)', 'text:100'],
                    'concern_detail' => ['Conc Desc (3rd Level)', 'text:255'],
                    'cause' => ['Cause (4th Level)', 'text:255'],
                    'binning_attribute' => ['Binning Attribute', 'note'],
                    'action_recommended' => ['Action Recommended', 'note'],
                ],
            ],
            'OEM_CONCERN_POST_SALES' => [
                'workbook' => self::CONCERN, 'tabs' => ['Post Sales'], 'table' => 'sls_post_concerns', 'source' => null,
                'key' => ['cccf_number'], 'mode' => 'upsert',
                'columns' => [
                    'branch' => ['Branch', 'text:100'],
                    'location_name' => ['Location Name', 'text:100'],
                    'cccf_number' => ['CCCF No', 'id:30'],
                    'cccf_date' => ['CCCF Date', 'date'],
                    'cccf_source' => ['CCCF Source', 'text:60'],
                    'reopened' => ['CCCF Reopen Y/N', 'text:10'],
                    'reopen_remarks' => ['Re Open Remarks', 'note'],
                    'customer_name' => ['Customer Name', 'text:150'],
                    'registration_number' => ['Reg. No.', 'id:30'],
                    'chassis_number' => ['Chassis No.', 'id:30'],
                    'model_group' => ['Model Group', 'text:100'],
                    'model_variant' => ['Model Variant Desc.', 'text:100'],
                    'voice_of_customer' => ['Concern Details / VOC', 'note'],
                    'followup_date' => ['Follow - Up Date', 'datetime'],   // owner 20-11: one Follow-Up Date & Time column
                    'followup_mode' => ['Follow - Up Mode', 'text:30'],
                    'doc_status' => ['Doc Status', 'text:30'],
                    'ccrm_remarks' => ['CCRM Remarks While Closing CCCF', 'note'],
                    'concern_status' => ['Concern Status', 'text:60'],
                    'closed_on' => ['Concern Closed On', 'date'],
                    'binning_category' => ['Binning Category', 'text:100'],
                    'binning_attributes' => ['Binning Attributes', 'text:255'],
                    'secondary_root_cause' => ['Secondary Root Cause', 'text:255'],
                    'sa_sc_name' => ['SA / SC Name', 'text:150'],   // owner 20-11: a user name → `sa_sc_code`
                ],
            ],
            'OEM_CONCERN_ITC' => [
                'workbook' => self::CONCERN, 'tabs' => ['ITC'], 'table' => 'sls_itc_interactions', 'source' => null,
                'key' => ['interaction_id'], 'mode' => 'upsert',
                'columns' => [
                    'interaction_id' => ['Interaction ID', 'id:30'],
                    'log_date' => ['Log Date', 'date'],
                    'interaction_status' => ['Interaction Status', 'text:30'],
                    'interaction_purpose' => ['Interaction Purpose', 'text:100'],
                    'customer_name' => ['Customer Name', 'text:150'],
                    'contact_number' => ['Contact Number', 'id:20'],
                    'model_group' => ['Model Grop', 'text:100'],
                    'registration_number' => ['Reg.No.', 'id:30'],
                    'remarks' => ['Remarks', 'note'],
                ],
            ],
        ];
    }

    /**
     * The sheet layouts of one workbook, keyed by sheet code (workbook order).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function forWorkbook(string $workbook): array
    {
        return array_filter(self::all(), fn (array $sheet) => $sheet['workbook'] === $workbook);
    }

    /**
     * The imported columns of one table (the union of its sheet layouts): field code => type; the widest text wins.
     *
     * @return array<string, string>
     */
    public static function columnsOf(string $table): array
    {
        $out = [];
        foreach (self::all() as $sheet) {
            if ($sheet['table'] !== $table) {
                continue;
            }
            foreach ($sheet['columns'] as $field => [, $type]) {
                if (! isset($out[$field]) || self::width($type) > self::width($out[$field])) {
                    $out[$field] = $type;
                }
            }
        }

        return $out;
    }

    /** The key fields of one table (the first sheet layout that fills it). @return list<string> */
    public static function keyOf(string $table): array
    {
        foreach (self::all() as $sheet) {
            if ($sheet['table'] === $table) {
                return $sheet['key'];
            }
        }

        return [];
    }

    /**
     * Whether a table's key may hold blanks (DEC-300: the service Concerns key is a combination of nine columns, any of
     * which may be empty — blank matches blank); otherwise every key column is required.
     */
    public static function keyAllowsBlanks(string $table): bool
    {
        foreach (self::all() as $sheet) {
            if ($sheet['table'] === $table) {
                return (bool) ($sheet['blank_keys'] ?? false);
            }
        }

        return false;
    }

    /** Registry column titles of every sheet layout: sheet code => field code => title (`SheetAliases::catalogue()`). @return array<string, array<string, string>> */
    public static function registryColumns(): array
    {
        return array_map(fn (array $sheet) => array_map(fn (array $column) => $column[0], $sheet['columns']), self::all());
    }

    /** The workbook a registry sheet code belongs to (null = not an OEM report sheet). */
    public static function isSheetCode(string $sheetCode): bool
    {
        return array_key_exists(strtoupper(trim($sheetCode)), self::all());
    }

    private static function width(string $type): int
    {
        return str_contains($type, ':') ? (int) explode(':', $type)[1] : 0;
    }
}
