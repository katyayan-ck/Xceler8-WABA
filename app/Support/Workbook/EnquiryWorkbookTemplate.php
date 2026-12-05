<?php

namespace App\Support\Workbook;

use App\Jobs\ImportEnquiriesJob;
use App\Models\CRM\Enquiry;
use App\Models\CRM\EnquiryFollowup;
use App\Models\CRM\OtfBooking;
use App\Models\CRM\TestDrive;
use App\Services\Sales\Enquiry\EnquiryImportLogService;
use App\Services\Utils\ImportSheetHeaderService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * The blank "CRM Data" enquiry workbook (DEC-296; was "CRM Sales") (Utilities → Imports → Sales → Export):
 *  - one sheet per sheet ImportEnquiriesJob reads, header row only; the columns the job consumes are highlighted;
 *  - a "Cutoff" sheet: per sheet, the date from which the next DMS export should start (worked out from the data
 *    already imported) and the rule behind it.
 * Columns (DEC-297) = the header row of the sheet's last upload, titles and order as the file had them
 * (`ImportSheetHeaderService`); before the first upload, the DMS export's (DMS_HEADERS, taken from i_port_karna.xlsx)
 * + any column the job reads that the export lacks (ImportEnquiriesJob::SHEET_COLUMNS). Cleaned from the DMS file: "Lost-Sub Reasons" → "Lost-Sub Reason"
 * (the title the job reads), Booking's trailing / non-breaking spaces, Long's untitled and "." columns.
 */
final class EnquiryWorkbookTemplate
{
    public const FILE_NAME = 'CRM Data';   // DEC-296 (was CRM Sales)

    /** Sheet name => ImportEnquiriesJob::SHEET_COLUMNS key, in the job's reading order. */
    public const SHEETS = [
        'Virtual' => 'VIRTUAL',
        'Hyperlocal' => 'HYPERLOCAL',
        'Quick' => 'QUICK',
        'Long' => 'LONG',
        'Follow Up' => 'FOLLOWUP',
        'Test Drive' => 'TESTDRIVE',
        'Total Booking' => 'BOOKING',   // DEC-296: the former Booking sheet
        'Live Booking' => 'BOOKING',    // DEC-296: same columns, its own table
    ];

    /** The Cutoff sheet's "Logic" column (owner's rules, DEC-266 — 12-11-2026; DEC-296: Reference / Whatsapp removed). */
    public const LOGIC = [
        'Virtual' => 'The last date of submission — the newest call date imported (DEC-301)',
        'Hyperlocal' => 'Client CRM Status to be checked for Pending with oldest Enquiry Date (call start) — fresh data to be filled in from that date',
        'Quick' => 'Status to be selected as New with oldest Quick Enquiry Date — fresh data to be filled in from that date',
        'Long' => 'Enquiry Stage to be selected as Booking, Quotation, Enquiry, Test Drive with oldest Enquiry Date — fresh data to be filled in from that date',
        'Follow Up' => 'Enquiry Status to be selected as Booking, Quotation, Enquiry, Test Drive with Follow Up Status as Open, oldest Planned Follow Up Date — fresh data to be filled in from that date',
        'Test Drive' => 'Test Drive Stage to be selected as In Progress and Booked with oldest TD Created Date — fresh data to be filled in from that date',
        'Total Booking' => 'Total Bookings: Booking Status to be selected as Booked and Allotted with oldest Booking Date — fresh data to be filled in from that date',
        'Live Booking' => 'Direct data to be downloaded from DMS for Pending Bookings (no cut-off)',
    ];

    /** Sheets without a cut-off date (DEC-296: Live Booking replaces its whole list on every upload). */
    public const NO_CUTOFF = ['Live Booking'];

    /** The Cut-Off Date cell of a sheet that has a rule but no data imported yet (DEC-266: never a blank date). */
    public const NO_DATA = 'No data yet — export all';

    private const FILL_CONSUMED = 'C6EFCE';   // green: the import reads this column

    private const FILL_OTHER = 'EDEDED';      // grey: in the DMS export, not read

    public const DMS_HEADERS = [
        'Virtual' => [
            'Zone',
            'AO',
            'City',
            'Carline',
            'Dealer',
            'DealerType',
            'Location Code',
            'Parent Code',
            'Outlet Code',
            'Virtual No',
            'Call Status',
            'Connected_To',
            'Call Duration',
            'Dealer Number',
            'Customer Number',
            'Starting Date',
            'Recording Url',
            'Sub Source',
        ],
        'Hyperlocal' => [
            'Leads-ID',
            'Name',
            'Email',
            'Phone-Number',
            'Call-Start-Time',
            'Call-End-Time',
            'Call-Recording-URL',
            'Call-Duration-in-Seconds',
            'Call-Status',
            'Call-Type',
            'Notes',
            'Lead-Status',
            'Multi-Visit',
            'Lead-Intent',
            'Lead-Type',
            'Lead-For',
            'Medium',
            'Source',
            'Client-CRM-Status',
            'Client-CRM-Message',
            'Enquiry-Status',
            'Enquiry-Date',
            'Model',
            'Dealer-Code',
            'Location-Name',
            'Location-Address',
            'Location-City',
            'Location-State',
            'Location-Region',
            'Location-Pincode',
            'Lead-Date',
            'Lead-Month',
            'Lead-Day',
            'Lead-Year',
            'Lead-Time',
            'Last-Modified',
        ],
        'Quick' => [
            'Dealer Name',
            'Dealer Location',
            'Sales Consultant',
            'SC Mile Id',
            'Sales Manager',
            'Customer Name',
            'Mobile Phone',
            'Email',
            'Product Family',
            'Quantity',
            'Variant Description',
            'Color',
            'Fuel Type',
            'Seating Capacity',
            'Quick Enquiry Number',
            'Enquiry Number',
            'Enquiry Type',
            'Enquiry Source',
            'Enquiry Sub Source',
            'Mitra Name',
            'Created By',
            'Mitra Code',
            'Likely Purchase In Days',
            'Status',
            'Quick Enquiry Date',
            'Quick Enquiry Assignment DateTime',
            'Test Drive Number',
            'Test Drive Stage',
            'Completed Followup Count',
            'First Planned Followup',
            'First Actual Followup',
            'Recent Planned Followup',
            'Recent Actual Followup',
            'First Followup Remarks',
            'Next Planned Followup',
            'Followup Type',
            'Follow-up Remarks Type',
            'Lost-Reason',
            'Lost-Sub Reason',
            'Lost-Detailed Reason',
            'Lost remarks by Sales Consultant',
            'Lost to Make',
            'Lost to Model',
            'TD Count',
            'Ro Number',
            'Service Advisor Name',
        ],
        'Long' => [
            'Dealer Name',
            'Dealer Location',
            'Sales Consultant',
            'SC Mile Id',
            'Sales Manager',
            'Enquiry Number',
            'DMS Enquiry Number',
            'Purchase Type',
            'Enquiry Type',
            'Enquiry Source',
            'Enquiry Sub Source',
            'Mitra Name',
            'Stage',
            'Enquiry Date',
            'Enq Assign Date',
            'Customer Name',
            'Customer Phone',
            'Customer Email',
            'Customer Address',
            'Tehsil',
            'District',
            'Postal Code',
            'Product Family',
            'Variant Description',
            'Color',
            'Fuel Type',
            'Seating Capacity',
            'Priority',
            'Likely Purchase In Days',
            'Likely Purchase',
            'Customer Type',
            'Customer Corporate Name',
            'Existing vehicle Latest1',
            'Existing vehicle Latest2',
            'Existing vehicle Latest3',
            'Intrested In Exchange',
            'Exchange Vehicle KMs Reading',
            'Need for value added product?',
            'Value Added Product',
            'Test Drive Generated',
            'Testdrive Number',
            'Test Drive Stage',
            'Completed Followup Count',
            'TD Count',
            'First Planned Followup',
            'First Actual Followup',
            'First Followup Type',
            'First Followup Remarks Type',
            'Recent Planned Followup',
            'Recent Actual Followup',
            'Recent Followup Remarks',
            'Recent Followup SC Remark',
            'Next Planned Followup',
            'Lost-Reason',
            'Lost-Sub Reason',
            'Lost-Detailed Reason',
            'Lost remarks by Sales Consultant',
            'Lost to Make',
            'Lost to Model',
            'Ro Number',
            'Service Advisor Name',
        ],
        'Follow Up' => [
            'Dealer Name',
            'Dealer Location',
            'Sales Consultant',
            'SC Mile Id',
            'Sales Manager',
            'Followup Type',
            'Followup Status',
            'Enquiry Assign Date',
            'Planned Followup Date',
            'Actual Followup Date',
            'Actual followup call duration',
            'Enquiry Date',
            'Enquiry Number',
            'DMS Enquiry Number',
            'Purchase Type',
            'Deviation Stage',
            'Enquiry Type',
            'Enquiry Source',
            'Enquiry Sub Source',
            'Mitra Name',
            'Enquiry Status',
            'Customer Name',
            'Customer Phone',
            'Model Name',
            'Variant Description',
            'Seating Capacity',
            'Fuel Type',
            'Color',
            'Remark',
            'Remark Type',
            'Comments',
        ],
        'Test Drive' => [
            'Dealer Name',
            'Dealer Location',
            'Sales Consultant',
            'SC Mile Id',
            'Sales Manager',
            'Test Drive Number',
            'Stage',
            'Sub Status',
            'TD Created Date',
            'Scheduled TD Start Time',
            'Scheduled TD End Time',
            'Actual TD End Time',
            'Actual TD Start Time',
            'TD Address',
            'Product Family',
            'Variant Description',
            'TD Vehicle Name',
            'Customer Name',
            'Customer Phone',
            'Customer address',
            'Purchase Type',
            'Enquiry Number',
            'Enquiry Type',
            'Enquiry Source',
            'Enquiry SubSource',
            'Mitra Name',
            'DMS Enquiry Number',
            'Lead Name',
            'Lead Phone',
            'Reschedule Reason',
            'Cancel Reason',
            'Customer Overall Rating',
        ],
        'Total Booking' => [
            'Dealer Location Name',
            'Booking Number',
            'Booking Date',
            'SC Code',
            'Booking Status',
            'Booking Cancellation Date',
            'SC Name',
            'SC Status',
            'Model Group',
            'Model Variant',
            'Seating',
            'Color',
            'OEM Model Code',
            'Model Description',
            'Enquiry Type',
            'Enquiry Source',
            'Booking Customer Code',
            'Booking Customer Name',
            'Booking Customer Address',
            'Booking Customer City',
            'Booking Customer Tehsil',
            'Booking Customer District',
            'Billing Customer PAN Number',
            'Billing Customer TAN Number',
            'Billing Customer Aadhaar Number',
            'Billing Customer Code',
            'Billing Customer Name',
            'Billing Customer Address',
            'Billing Customer City',
            'Billing Customer Tehsil',
            'Billing Customer District',
            'Financer Name',
            'Financer Branch',
            'Invoice No.',
            'Evaluation ID',
            'Evaluation Date',
            'Loyalty Scheme Name',
            'Loyalty Scheme Amount',
            'Loyalty Make',
            'Loyalty Model',
            'Exchange Indicator',
            'Exchange Old Reg No.',
            'Exchange Scheme Name',
            'Exchange Scheme Amount',
            'Exchange Make',
            'Exchange Model',
            'Mitra Type',
            'Mitra Name',
            'Mitra ID',
            'Cancellation Request Date',
            'Cancellation Approval Status',
            'Cancellation Approver Name',
            'Cancellation Approval Date',
            'Booking Cancel Reason',
            'Booking Cancel Remarks',
            'M1 MMFSL',
            'SO Number',
            'Auto EDCM Order Status',
            'Auto EDCM Order Transfer Date',
            'SAP Response',
            'Online Order Number',
            'Booking Transfer- From Branch',
            'Booking Transfer-From SC',
            'Booking Transfer-To SC',
            'Booking Transfer-To Branch',
            'Booking Transfer Date',
            'OTF Number',
        ],
    ];

    /**
     * The template columns of one sheet. DEC-297: the header row of the sheet's last upload, as the file had it
     * (`ImportSheetHeaderService`); before the first upload, the DMS columns, then any column the job reads that they lack.
     *
     * @return list<string>
     */
    public static function headers(string $sheet): array
    {
        $last = app(ImportSheetHeaderService::class)->last(EnquiryImportLogService::TYPE, $sheet);
        if ($last !== null) {
            return $last;
        }
        $dms = self::DMS_HEADERS[$sheet === 'Live Booking' ? 'Total Booking' : $sheet] ?? [];   // DEC-296: same columns

        return array_values(array_merge($dms, array_diff(self::consumed($sheet), $dms)));
    }

    /**
     * Which of a sheet's header titles the job reads (DEC-297: an upload's titles may be other names the owner
     * registered for a column, DEC-215 — they count too).
     *
     * @param  list<string>  $headers
     * @return array<int, bool> column index => read by the import
     */
    public static function consumedFlags(string $sheet, array $headers): array
    {
        $type = self::SHEETS[$sheet] ?? '';
        $read = array_flip(self::consumed($sheet));
        $named = SheetAliases::apply('ENQUIRY_'.$type, $headers, ImportEnquiriesJob::registryColumns()['ENQUIRY_'.$type] ?? []);
        $flags = [];
        foreach ($headers as $i => $title) {
            $flags[$i] = isset($read[trim((string) ($named[$i] ?? $title))]);
        }

        return $flags;
    }

    /** The columns ImportEnquiriesJob reads from one sheet. */
    public static function consumed(string $sheet): array
    {
        return ImportEnquiriesJob::SHEET_COLUMNS[self::SHEETS[$sheet] ?? ''] ?? [];
    }

    /**
     * Each sheet's cut-off date, worked out from the data already imported (LOGIC, owner's rules — DEC-266). Null = no
     * rule (Live Booking) or nothing imported yet. Statuses are compared without case (the DMS spelling varies).
     *
     * @return array<string, ?Carbon>
     */
    public static function cutOffs(): array
    {
        $open = ['booking', 'quotation', 'enquiry', 'test drive'];
        $rules = [
            // DEC-301 (owner 21-11: "last date of submission"): the newest call date of the Virtual enquiries
            'Virtual' => fn () => Enquiry::withoutGlobalScopes()->where('origin', 'VIRTUAL')->max('virtual_call_date'),
            // oldest enquiry date of the Hyperlocal enquiries whose Client CRM Status is Pending — the Hyperlocal sheet's
            // enquiry date is its call start, which the import stores as virtual_call_date
            'Hyperlocal' => fn () => Enquiry::withoutGlobalScopes()->where('origin', 'HYPERLOCAL')
                ->whereRaw('LOWER(client_crm_status) = ?', ['pending'])->min('virtual_call_date'),
            // oldest Quick enquiry date of the enquiries whose Quick status is New
            'Quick' => fn () => Enquiry::withoutGlobalScopes()->whereRaw('LOWER(quick_status) = ?', ['new'])->min('quick_enquiry_date'),
            // oldest enquiry date of the enquiries in stage Booking / Quotation / Enquiry / Test Drive
            'Long' => fn () => Enquiry::withoutGlobalScopes()->whereRaw('LOWER(stage) IN (?, ?, ?, ?)', $open)->min('enquiry_date'),
            // oldest planned follow-up date of the Open follow-ups of enquiries in status Booking / Quotation / Enquiry / Test Drive
            'Follow Up' => fn () => EnquiryFollowup::withoutGlobalScopes()->whereRaw('LOWER(followup_status) = ?', ['open'])
                ->whereRaw('LOWER(enquiry_status) IN (?, ?, ?, ?)', $open)->min('planned_followup_date'),
            // oldest TD created date of the test drives Booked / In Progress in DMS — stored as Scheduled (DEC-181) — not ended
            'Test Drive' => fn () => TestDrive::withoutGlobalScopes()->where('stage', 'Scheduled')->whereNull('actual_td_end_time')
                ->min('td_created_date'),
            // Total Bookings: oldest booking date of the bookings whose status is Booked / Allotted
            'Total Booking' => fn () => OtfBooking::withoutGlobalScopes()->whereRaw('LOWER(status) IN (?, ?)', ['booked', 'allotted'])
                ->min('booking_date'),
        ];

        $out = array_fill_keys(array_keys(self::SHEETS), null);
        foreach ($rules as $sheet => $rule) {
            try {
                $value = $rule();
                $out[$sheet] = $value ? Carbon::parse($value) : null;
            } catch (\Throwable $e) {
                Log::warning("Enquiry template: cut-off of [{$sheet}] not worked out", ['error' => $e->getMessage()]);
            }
        }

        return $out;
    }

    /** The blank workbook: every sheet's header row (consumed columns highlighted) and the Cutoff sheet. */
    public static function blank(): Spreadsheet
    {
        $book = new Spreadsheet;
        $book->removeSheetByIndex(0);

        foreach (array_keys(self::SHEETS) as $name) {
            $sheet = $book->createSheet()->setTitle($name);
            $headers = self::headers($name);
            $consumed = self::consumedFlags($name, $headers);
            $sheet->fromArray([$headers], null, 'A1', true);

            foreach (array_keys($headers) as $i) {
                $cell = $sheet->getCell([$i + 1, 1]);
                $style = $cell->getStyle();
                $style->getFill()->setFillType('solid')->getStartColor()->setRGB($consumed[$i] ? self::FILL_CONSUMED : self::FILL_OTHER);
                $style->getFont()->setBold($consumed[$i]);
                $sheet->getColumnDimensionByColumn($i + 1)->setAutoSize(true);
            }
            $sheet->freezePane('A2');
        }

        self::addCutoffSheet($book);
        $book->setActiveSheetIndex(0);

        return $book;
    }

    private static function addCutoffSheet(Spreadsheet $book): void
    {
        $sheet = $book->createSheet()->setTitle('Cutoff');
        $sheet->fromArray([['File Name', 'Sheet Name', 'Cut-Off Date', 'Logic']], null, 'A1');
        $sheet->getStyle('A1:D1')->getFont()->setBold(true);
        $sheet->getStyle('A1:D1')->getFill()->setFillType('solid')->getStartColor()->setRGB('D9E1F2');

        $row = 2;
        foreach (self::cutOffs() as $name => $date) {
            $sheet->setCellValue("A{$row}", self::FILE_NAME);
            $sheet->setCellValue("B{$row}", $name);
            if ($date) {
                $sheet->setCellValue("C{$row}", ExcelDate::PHPToExcel($date));
                $sheet->getStyle("C{$row}")->getNumberFormat()->setFormatCode('dd-mmm-yyyy hh:mm');
            } elseif (in_array($name, self::NO_CUTOFF, true)) {
                $sheet->setCellValue("C{$row}", '—');   // DEC-296: no cut-off (the list is replaced on every upload)
            } elseif ((self::LOGIC[$name] ?? '') !== '') {
                $sheet->setCellValue("C{$row}", self::NO_DATA);   // DEC-266: a rule without data never shows a blank date
            }
            $sheet->setCellValue("D{$row}", self::LOGIC[$name] ?? '');
            $row++;
        }
        // DEC-297: the Pre / Post Sales Concerns rows moved to the Concern Data workbook

        $row++;
        $sheet->setCellValue("A{$row}", 'Header colours in the sheets:');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $sheet->setCellValue('A'.($row + 1), 'Green');
        $sheet->getStyle('A'.($row + 1))->getFill()->setFillType('solid')->getStartColor()->setRGB(self::FILL_CONSUMED);
        $sheet->setCellValue('B'.($row + 1), 'Read by the import');
        $sheet->setCellValue('A'.($row + 2), 'Grey');
        $sheet->getStyle('A'.($row + 2))->getFill()->setFillType('solid')->getStartColor()->setRGB(self::FILL_OTHER);
        $sheet->setCellValue('B'.($row + 2), 'In the DMS export, not read');

        foreach (['A' => 16, 'B' => 26, 'C' => 24] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }
        $sheet->getColumnDimension('D')->setWidth(110);
        $sheet->getStyle('D:D')->getAlignment()->setWrapText(true);
        $sheet->freezePane('A2');
    }

    /** The Xlsx writer for a built workbook. */
    public static function writer(Spreadsheet $book): Xlsx
    {
        return new Xlsx($book);
    }
}
