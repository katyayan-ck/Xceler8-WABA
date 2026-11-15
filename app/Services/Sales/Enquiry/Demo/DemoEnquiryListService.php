<?php

declare(strict_types=1);

namespace App\Services\Sales\Enquiry\Demo;

use App\Services\Sales\Enquiry\WhatsappEnquiryService;
use App\Support\Ui\RowAction;
use Illuminate\Support\Carbon;

/**
 * Demo data for the three enquiry list screens of the WABA edition (Sales → Enquiry): WhatsApp Campaign Enquiries,
 * Unassigned Quick Enquiries and Unassigned Long Enquiries. Same columns, toolbar and flow as the main Xceler8 app;
 * the rows are fictional (resources/demo/enquiries.json — edit it freely). The WhatsApp list also shows, on top, the
 * real enquiries pushed through WhatsappEnquiryService::createCampaignEnquiry() / create(), so an integration can see
 * its own enquiries arrive. Searching, sorting and AG Grid column filters run in memory.
 *
 *   $svc = app(DemoEnquiryListService::class);
 *   $svc->page('whatsapp', ['startRow' => 0, 'endRow' => 50, 'searchText' => 'ravi']);   // ['rows' => [...], 'lastRow' => 12]
 *   $svc->find('demo-900001');                                                           // one row, or null
 */
final class DemoEnquiryListService
{
    public const WHATSAPP = 'whatsapp';

    public const UNASSIGNED_QUICK = 'unassigned_quick';

    public const UNASSIGNED_LONG = 'unassigned_long';

    /** list type => [title, route name] */
    public const LISTS = [
        self::WHATSAPP => ['WhatsApp Campaign Enquiries', 'sales.enquiry.whatsapp-campaign'],
        self::UNASSIGNED_QUICK => ['Unassigned Quick Enquiries', 'sales.enquiry.unassigned-quick'],
        self::UNASSIGNED_LONG => ['Unassigned Long Enquiries', 'sales.enquiry.unassigned-long'],
    ];

    private const FIXTURE = 'demo/enquiries.json';

    /** @var list<array<string, mixed>>|null */
    private ?array $demoRows = null;

    public function __construct(private readonly WhatsappEnquiryService $whatsapp) {}

    /** Whether $listType is one of the three demo lists. */
    public function isList(string $listType): bool
    {
        return isset(self::LISTS[$listType]);
    }

    /**
     * The grid columns of a list (the main app's column sets; `action` is pinned right by the page).
     *
     * @return list<array<string, mixed>>
     */
    public function columns(string $listType): array
    {
        $action = ['field' => 'action', 'headerName' => 'Action', 'pinned' => 'right', 'sortable' => false, 'filter' => false,
            'suppressSizeToFit' => true, 'cellClass' => 'text-center p-0 action-cell'];

        if ($listType === self::WHATSAPP) {
            return [...array_map(fn (array $c) => ['field' => $c[0], 'headerName' => $c[1]], self::WHATSAPP_COLUMNS), $action];
        }

        return [...array_map(fn (array $c) => ['field' => $c[0], 'headerName' => $c[1]], [...self::BASE_COLUMNS, ...self::MID_COLUMNS]), $action];
    }

    /**
     * Fields shown before the user customises the headers.
     *
     * @return list<string>
     */
    public function defaultColumns(string $listType): array
    {
        return $listType === self::WHATSAPP
            ? [...array_column(self::WHATSAPP_COLUMNS, 0), 'action']
            : self::DEFAULT_FIELDS;
    }

    /**
     * Rows per list, for the menu badges.
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        $out = [];
        foreach (array_keys(self::LISTS) as $list) {
            $out[$list] = count($this->rowsOf($list));
        }

        return $out;
    }

    /**
     * One page of a list for the AG Grid infinite model. `$q`: startRow, endRow (none = every row, for exports),
     * searchText, sortModel [{colId, sort}], filterModel (AG Grid text filters).
     *
     * @param  array<string, mixed>  $q
     * @return array{rows: list<array<string, mixed>>, lastRow: int}
     */
    public function page(string $listType, array $q): array
    {
        $rows = $this->rowsOf($listType);
        $rows = $this->search($rows, trim((string) ($q['searchText'] ?? '')));
        $rows = $this->filter($rows, (array) ($q['filterModel'] ?? []));
        $rows = $this->sort($rows, (array) ($q['sortModel'] ?? []));
        $total = count($rows);
        $start = max(0, (int) ($q['startRow'] ?? 0));
        $slice = isset($q['endRow']) ? array_slice($rows, $start, max(1, (int) $q['endRow'] - $start)) : $rows;

        $out = [];
        foreach ($slice as $i => $row) {
            $row['serial_no'] = $start + $i + 1;
            $row['action'] = $this->actions($row);
            $out[] = $row;
        }

        return ['rows' => $out, 'lastRow' => $total];
    }

    /**
     * One row by its key (`demo-900001` or, for pushed WhatsApp enquiries, `live-123`), or null.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $key): ?array
    {
        foreach ([...$this->liveRows(), ...$this->demo()] as $row) {
            if ($row['key'] === $key) {
                return $row;
            }
        }

        return null;
    }

    /**
     * The view page's cards: title => [field => label] (the main app's enquiry view, read-only).
     *
     * @return array<string, array<string, string>>
     */
    public function sections(array $row): array
    {
        $labels = [];
        foreach ([...self::WHATSAPP_COLUMNS, ...self::BASE_COLUMNS, ...self::MID_COLUMNS] as [$field, $label]) {
            $labels[$field] ??= $label;
        }
        $out = [];
        foreach (self::SECTIONS as $title => $fields) {
            if ($title === 'WhatsApp Campaign Details' && ($row['list_type'] ?? '') !== self::WHATSAPP) {
                continue;
            }
            $out[$title] = array_combine($fields, array_map(fn (string $f) => $labels[$f] ?? ucwords(str_replace('_', ' ', $f)), $fields));
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function rowsOf(string $listType): array
    {
        $demo = array_values(array_filter($this->demo(), fn (array $r) => $r['list_type'] === $listType));

        return $listType === self::WHATSAPP ? [...$this->liveRows(), ...$demo] : $demo;
    }

    /** @return list<array<string, mixed>> */
    private function demo(): array
    {
        if ($this->demoRows === null) {
            $json = json_decode((string) @file_get_contents(resource_path(self::FIXTURE)), true);
            $this->demoRows = array_map(fn (array $r) => ['key' => 'demo-'.$r['id'], 'is_demo' => true] + $r, (array) ($json['rows'] ?? []));
        }

        return $this->demoRows;
    }

    /**
     * WhatsApp campaign enquiries really stored here (pushed by an integration), newest first, as list rows.
     *
     * @return list<array<string, mixed>>
     */
    private function liveRows(): array
    {
        $out = [];
        foreach ($this->whatsapp->whatsappList(0, 500)['rows'] as $r) {
            $at = fn (?string $v, string $f) => $v ? Carbon::parse($v)->format($f) : '';
            $out[] = [
                'key' => 'live-'.$r['enquiry_id'], 'is_demo' => false, 'id' => $r['enquiry_id'], 'list_type' => self::WHATSAPP,
                'x8_enquiry_no' => $r['enquiry_no'], 'x8_enquiry_date' => $at($r['lead_datetime'], 'd-m-Y H:i'),
                'campaign_id' => $r['campaign_id'] ?? '', 'campaign_name' => $r['campaign_name'], 'campaign_date' => $at($r['campaign_date'], 'd-m-Y'),
                'campaign_segment' => $r['campaign_segment'], 'campaign_model' => $r['campaign_model'], 'name' => $r['customer_name'],
                'mobile' => $r['customer_mobile'], 'model_name' => $r['model'], 'variant_name' => $r['variant'], 'pincode' => $r['pincode'],
                'vpo' => $r['vpo'], 'tehsil' => $r['tehsil'], 'district' => $r['district'], 'x8_sc_code' => $r['x8_sc_code'],
                'x8_sc_mile_id' => $r['x8_sc_mile_id'], 'x8_sc_branch' => $r['x8_sc_branch'], 'x8_sc_location' => $r['x8_sc_location'],
                'oem_enquiry_no' => $r['oem_enquiry_no'], 'source_code' => 'WhatsApp', 'sub_source' => 'Campaign', 'stage' => 'Open',
            ];
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function search(array $rows, string $text): array
    {
        if ($text === '') {
            return $rows;
        }
        $needle = mb_strtolower($text);

        return array_values(array_filter($rows, function (array $r) use ($needle): bool {
            foreach ($r as $k => $v) {
                if ($k !== 'action' && is_scalar($v) && str_contains(mb_strtolower((string) $v), $needle)) {
                    return true;
                }
            }

            return false;
        }));
    }

    /**
     * AG Grid text filters (single or two conditions joined by AND / OR).
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $model
     * @return list<array<string, mixed>>
     */
    private function filter(array $rows, array $model): array
    {
        foreach ($model as $field => $f) {
            if (! is_array($f)) {
                continue;
            }
            $conditions = isset($f['conditions']) ? (array) $f['conditions'] : [$f];
            $any = strtoupper((string) ($f['operator'] ?? 'AND')) === 'OR';
            $rows = array_values(array_filter($rows, function (array $r) use ($field, $conditions, $any): bool {
                $value = mb_strtolower((string) ($r[$field] ?? ''));
                $hits = array_map(fn ($c) => $this->matches($value, (array) $c), $conditions);

                return $any ? in_array(true, $hits, true) : ! in_array(false, $hits, true);
            }));
        }

        return $rows;
    }

    /** @param  array<string, mixed>  $c */
    private function matches(string $value, array $c): bool
    {
        $term = mb_strtolower((string) ($c['filter'] ?? ''));

        return match ($c['type'] ?? 'contains') {
            'equals' => $value === $term,
            'notEqual' => $value !== $term,
            'startsWith' => str_starts_with($value, $term),
            'endsWith' => str_ends_with($value, $term),
            'notContains' => ! str_contains($value, $term),
            'blank' => $value === '',
            'notBlank' => $value !== '',
            default => str_contains($value, $term),
        };
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<int, mixed>  $sortModel
     * @return list<array<string, mixed>>
     */
    private function sort(array $rows, array $sortModel): array
    {
        $s = $sortModel[0] ?? null;
        if (! is_array($s) || empty($s['colId'])) {
            return $rows;
        }
        $field = (string) $s['colId'];
        $dir = ($s['sort'] ?? 'asc') === 'desc' ? -1 : 1;
        usort($rows, fn (array $a, array $b) => $dir * strnatcasecmp((string) ($a[$field] ?? ''), (string) ($b[$field] ?? '')));

        return $rows;
    }

    /**
     * The row's action icons: View opens the demo view page; Send is the WhatsApp integration point (the page fires a
     * `waba:send` browser event with the row); Edit / Quotation / Book are shown for the flow only.
     *
     * @param  array<string, mixed>  $row
     */
    private function actions(array $row): string
    {
        $data = ['data-key' => $row['key'], 'data-name' => (string) ($row['name'] ?? ''), 'data-mobile' => (string) ($row['mobile'] ?? ''),
            'data-segment' => (string) ($row['segment_name'] ?? $row['campaign_segment'] ?? ''), 'data-list' => (string) $row['list_type']];

        return '<div class="d-flex justify-content-center gap-2">'
            .RowAction::link('view', route('sales.enquiry.demo.view', ['key' => $row['key']]))
            .RowAction::button('send', ['class' => 'js-waba-send'] + $data, 'WhatsApp — send a message to this customer (integration point)')
            .RowAction::button('edit', ['class' => 'js-demo-only'], 'Edit — not part of the WABA edition')
            .RowAction::button('quote', ['class' => 'js-demo-only'], 'Quotation — not part of the WABA edition')
            .RowAction::button('book', ['class' => 'js-demo-only'], 'Book — not part of the WABA edition')
            .'</div>';
    }

    /** [field, header] of the WhatsApp list (the main app's set, plus the campaign id — DEC-271). */
    private const WHATSAPP_COLUMNS = [
        ['serial_no', 'S.No.'], ['x8_enquiry_no', 'X8 Enquiry No.'], ['x8_enquiry_date', 'Lead Date & Time'],
        ['campaign_id', 'Whatsapp Campaign ID'], ['campaign_name', 'Whatsapp Campaign Name'], ['campaign_date', 'Whatsapp Campaign Date'],
        ['campaign_segment', 'Whatsapp Campaign Segment'], ['campaign_model', 'Whatsapp Campaign Model'], ['name', 'Customer Name'],
        ['mobile', 'Customer Contact No.'], ['model_name', 'Model'], ['variant_name', 'Variant'], ['pincode', 'Pin Code'], ['vpo', 'VPO'],
        ['tehsil', 'Tehsil'], ['district', 'District'], ['x8_sc_code', 'X8 Assigned SC'], ['x8_sc_mile_id', 'X8 Assigned SC Mile ID'],
        ['x8_sc_branch', 'X8 Assigned SC Branch'], ['x8_sc_location', 'X8 Assigned SC Location'], ['oem_enquiry_no', 'OEM Enquiry No.'],
    ];

    private const BASE_COLUMNS = [
        ['serial_no', 'S.No.'], ['x8_enquiry_no', 'X8 Enquiry No.'], ['x8_enquiry_date', 'X8 Enquiry Date'],
        ['x8_enquiry_assign_date', 'X8 Enquiry Assign Date'], ['oem_enquiry_no', 'OEM Enquiry No.'], ['oem_enquiry_date', 'OEM Enquiry Date'],
        ['oem_enquiry_assign_date', 'OEM Enquiry Assign Date'], ['oem_quick_enquiry_no', 'OEM Quick Enquiry No.'],
        ['oem_quick_enquiry_date', 'OEM Quick Enquiry Date'], ['oem_quick_enquiry_assign_date', 'OEM Quick Enquiry Assign Date'],
        ['enquiry_type', 'OEM Enquiry Type'], ['source_code', 'OEM Enquiry Source'], ['sub_source', 'OEM Enquiry Sub Source'],
        ['likely_purchase_date', 'Likely Purchase In Days'], ['x8_quotation_no', 'X8 Quotation No.'], ['x8_quotation_date', 'X8 Quotation Date'],
        ['oem_booking_no', 'OEM Booking No.'], ['oem_booking_date', 'OEM Booking Date'], ['oem_otf_no', 'OEM OTF No.'],
        ['x8_booking_no', 'X8 Booking No.'], ['x8_booking_date', 'X8 Booking Date'],
    ];

    private const MID_COLUMNS = [
        ['segment_name', 'Segment'], ['model_name', 'Model'], ['variant_name', 'Variant'], ['color_name', 'Color'], ['fuel_type', 'Fuel Type'],
        ['transmission', 'Transmission'], ['drivetrain', 'Drivetrain'], ['seating', 'Seating'], ['usage_area', 'Usage Area'],
        ['km_travelled_daily', 'KM Travelled Daily'], ['application_type', 'Application Type'], ['application', 'Application'],
        ['has_ev', 'Has EV?'], ['name', 'Customer Name'], ['care_of_type', 'Care Of'], ['care_of', 'Care Of Name'], ['mobile', 'Contact No.'],
        ['alternate_mobile', 'Alternate Contact No.'], ['email', 'Email'], ['gender', 'Gender'], ['pincode', 'Pincode'], ['territory', 'Territory'],
        ['tehsil', 'Tehsil'], ['district', 'District'], ['city', 'State'], ['address', 'Address'], ['purchase_type', 'Purchase Type'],
        ['purchase_type_crm', 'Purchase Type (CRE)'], ['expected_price', 'Expected Price'], ['offered_price', 'Offered Price'],
        ['exchange_bonus', 'Exchange Bonus'], ['price_gap', 'Price Gap'], ['fin_mode', 'Finance Mode'], ['financier_name', 'Financier'],
        ['loan_status', 'Loan Status'], ['x8_sc_code', 'X8 Assigned SC'], ['x8_sc_mile_id', 'X8 Assigned SC Mile ID'],
        ['x8_sc_branch', 'X8 Assigned SC Branch'], ['x8_sc_location', 'X8 Assigned SC Location'], ['sc_name', 'OEM Assigned SC'],
        ['sc_mile_id', 'OEM Assigned SC Mile ID'], ['oem_sc_branch', 'OEM Assigned SC Branch'], ['oem_sc_location', 'OEM Assigned SC Location'],
        ['occupation_type', 'Occupation Type'], ['customer_type', 'Customer Type'], ['occupation_sub_type', 'Occupation Sub Type'],
        ['company_name', 'Company Name'], ['dob', 'D.O.B.'], ['marital_status', 'Marital Status'], ['marriage_date', 'Marriage Date'],
        ['age_group', 'Age Group'], ['consid_brand', 'Consideration Make'], ['consid_model', 'Consideration Model'],
        ['consid_variant', 'Consideration Variant'], ['fup_count', 'FUP Count'], ['followup_type', 'FUP Type'],
        ['recent_planned_followup_date', 'Planned FUP Date & Time'], ['recent_actual_followup_date', 'Actual FUP Date & Time'],
        ['call_duration', 'FUP Call Duration'], ['deviation_stage', 'FUP Deviation Stage'], ['remarks', 'FUP Remarks'],
        ['followup_remarks_type', 'FUP Remarks Type'], ['comments', 'FUP Comments'], ['stage', 'Enquiry Stage'], ['td_count', 'Test Drive Count'],
        ['test_drive_no', 'Test Drive No.'], ['td_date', 'Test Drive Date'], ['lost_reason', 'Lost Reason'], ['lost_sub_reason', 'Lost Sub Reason'],
        ['lost_detail_reason', 'Lost Detail Reason'], ['lost_remarks', 'Lost Remarks'], ['cre_fup_count', 'CRE FUP Count'],
        ['cre_planned_fup_date', 'CRE Planned FUP Date & Time'], ['cre_actual_fup_date', 'CRE Actual FUP Date & Time'],
        ['cre_fup_call_duration', 'CRE FUP Call Duration'], ['cre_fup_deviation_stage', 'CRE FUP Deviation Stage'],
        ['cre_enq_stage', 'CRE Enquiry Stage'], ['cre_customer_stage', 'CRE Customer Stage'], ['cre_fup_remarks', 'CRE FUP Remarks'],
        ['cre_next_fup_date', 'CRE Next FUP Date'],
    ];

    private const DEFAULT_FIELDS = [
        'serial_no', 'x8_enquiry_no', 'x8_enquiry_date', 'oem_enquiry_no', 'oem_quick_enquiry_no', 'source_code', 'sub_source',
        'x8_quotation_no', 'oem_booking_no', 'x8_booking_no', 'model_name', 'variant_name', 'color_name', 'fuel_type', 'transmission',
        'drivetrain', 'seating', 'name', 'mobile', 'alternate_mobile', 'tehsil', 'district', 'purchase_type', 'purchase_type_crm',
        'expected_price', 'price_gap', 'fin_mode', 'x8_sc_code', 'sc_name', 'dob', 'marital_status', 'consid_brand', 'consid_model',
        'consid_variant', 'recent_planned_followup_date', 'deviation_stage', 'stage', 'td_count', 'td_date', 'cre_planned_fup_date',
        'cre_next_fup_date', 'cre_enq_stage', 'cre_customer_stage', 'action',
    ];

    /** The view page's cards (the main app's enquiry view, read-only). */
    private const SECTIONS = [
        'WhatsApp Campaign Details' => ['campaign_id', 'campaign_name', 'campaign_date', 'campaign_segment', 'campaign_model'],
        'Enquiry Credentials' => ['x8_enquiry_no', 'x8_enquiry_date', 'x8_enquiry_assign_date', 'oem_enquiry_no', 'oem_enquiry_date',
            'oem_quick_enquiry_no', 'oem_quick_enquiry_date', 'enquiry_type', 'source_code', 'sub_source', 'likely_purchase_date'],
        'Vehicle Details' => ['segment_name', 'model_name', 'variant_name', 'color_name', 'fuel_type', 'transmission', 'drivetrain', 'seating'],
        'Customer Primary Details' => ['name', 'care_of_type', 'care_of', 'mobile', 'alternate_mobile', 'email', 'gender', 'pincode', 'vpo',
            'tehsil', 'district', 'city', 'address'],
        'Exchange & Finance' => ['purchase_type', 'purchase_type_crm', 'expected_price', 'offered_price', 'exchange_bonus', 'price_gap',
            'fin_mode', 'financier_name', 'loan_status'],
        'Sales Consultant Details' => ['x8_sc_code', 'x8_sc_mile_id', 'x8_sc_branch', 'x8_sc_location'],
        'Customer Secondary Details' => ['occupation_type', 'customer_type', 'dob', 'marital_status', 'age_group', 'usage_area',
            'km_travelled_daily', 'application_type', 'application', 'has_ev'],
        'Consideration Set' => ['consid_brand', 'consid_model', 'consid_variant'],
        'SC Follow Up Details' => ['fup_count', 'followup_type', 'recent_planned_followup_date', 'recent_actual_followup_date',
            'call_duration', 'deviation_stage', 'remarks', 'stage', 'td_count'],
        'CRE Enquiry Stage' => ['cre_fup_count', 'cre_planned_fup_date', 'cre_actual_fup_date', 'cre_enq_stage', 'cre_customer_stage',
            'cre_fup_remarks', 'cre_next_fup_date'],
    ];
}
