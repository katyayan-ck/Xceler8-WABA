<?php

namespace Tests\Feature\Sales;

use App\Jobs\ImportEnquiriesJob;
use App\Models\Core\ImportLog;
use App\Models\CRM\Enquiry;
use App\Models\CRM\OtfBooking;
use App\Models\CRM\OtfLiveBooking;
use App\Models\CRM\TestDrive;
use App\Services\Sales\Enquiry\EnquiryImportLogService;
use App\Support\Workbook\EnquiryWorkbookTemplate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * The CRM enquiry workbook import (to-do 1.1, DEC-093 / DEC-106: its table writes go through the models): a Virtual
 * sheet row creates an enquiry keyed by the customer number, the same number again updates it, a repeat inside one
 * file is merged, and the import-log row ends `completed` with the per-sheet stats. DEC-180: rows are formatted by
 * EnquiryService and never rejected — a broken rule is saved and listed as a warning; the Total Booking sheet is written
 * (BUG-292) and the Live Booking sheet replaces its list (DEC-296).
 */
class ImportEnquiriesJobTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @param  list<list<string>>  $rows  the Virtual sheet
     * @param  array<string, list<list<string>>>  $sheets  more sheets: name => [header row, data rows…]
     */
    private function workbook(array $rows, array $sheets = []): string
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle('Virtual')
            ->fromArray(array_merge([['Virtual No', 'Call Status', 'Call Duration', 'Customer Number', 'Starting Date']], $rows));
        foreach ($sheets as $name => $sheetRows) {
            // DEC-297: a sheet must carry every column the job reads — the ones a test leaves out are added blank
            $read = ImportEnquiriesJob::SHEET_COLUMNS[EnquiryWorkbookTemplate::SHEETS[$name] ?? ''] ?? [];
            $sheetRows[0] = [...$sheetRows[0], ...array_values(array_diff($read, $sheetRows[0]))];
            $book->createSheet()->setTitle($name)->fromArray($sheetRows);
        }
        $file = tempnam(sys_get_temp_dir(), 'enq').'.xlsx';
        (new Xlsx($book))->save($file);

        return $file;
    }

    private function import(array $rows, array $sheets = []): ImportLog
    {
        // DEC-234: the run is a row of the one import log (import_logs, type enquiry_workbook)
        $id = app(EnquiryImportLogService::class)->queue('test.xlsx', '', null);
        (new ImportEnquiriesJob($id, $this->workbook($rows, $sheets)))->handle();

        return ImportLog::query()->findOrFail($id);
    }

    public function test_the_blank_export_mirrors_the_last_upload_and_a_missing_read_column_refuses_the_sheet(): void
    {
        if (! Schema::hasTable('xlr8_utils_import_sheet_headers')) {
            $this->markTestSkipped('The test database has no xlr8_utils_import_sheet_headers (the DEC-297 migration is needed).');
        }
        $read = ImportEnquiriesJob::SHEET_COLUMNS['TESTDRIVE'];
        $header = ['Extra A', ...$read, 'Extra B'];
        $quick = array_values(array_diff(ImportEnquiriesJob::SHEET_COLUMNS['QUICK'], ['Status']));

        // the Quick sheet is built without the padding (the workbook() helper pads only the sheets it adds)
        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle('Test Drive')->fromArray([$header]);
        $book->createSheet()->setTitle('Quick')->fromArray([$quick]);
        $file = tempnam(sys_get_temp_dir(), 'enq').'.xlsx';
        (new Xlsx($book))->save($file);
        $id = app(EnquiryImportLogService::class)->queue('test.xlsx', '', null);
        (new ImportEnquiriesJob($id, $file))->handle();
        $stats = (array) ImportLog::query()->findOrFail($id)->stats;

        $this->assertSame($header, EnquiryWorkbookTemplate::headers('Test Drive'), 'the export mirrors the upload, extra columns included');
        $this->assertStringContainsString('Status not in the sheet', (string) ($stats['Quick']['note'] ?? ''));
        $this->assertNotSame($quick, EnquiryWorkbookTemplate::headers('Quick'), 'a refused sheet does not change its export');
        $flags = EnquiryWorkbookTemplate::consumedFlags('Test Drive', $header);
        $this->assertSame([false, true, false], [$flags[0], $flags[1], $flags[count($header) - 1]], 'only the read columns are highlighted');
    }

    public function test_virtual_rows_insert_then_update_by_customer_number(): void
    {
        $mobile = '9'.random_int(100000000, 999999999);

        $log = $this->import([
            ['VN-1', 'Missed', '00:00:30', $mobile, '2026-10-05 10:00:00'],
            ['VN-1', 'Answered', '00:01:10', $mobile, '2026-10-05 11:00:00'],   // same number in the file: merged
        ]);
        $this->assertSame(['success', 'enquiry_workbook'], [$log->status, $log->import_type], 'DEC-234: completed → success in the one log');
        $this->assertSame(1, $log->stats['Virtual']['inserted']);
        $this->assertSame(1, $log->stats['Virtual']['merged_duplicates_in_file']);

        $enquiry = Enquiry::withoutGlobalScopes()->where('mobile', $mobile)->firstOrFail();
        $this->assertSame(['VIRTUAL', 'TELEPHONE', 'Answered'], [$enquiry->origin, $enquiry->enquiry_type, $enquiry->call_status]);

        $again = $this->import([['VN-1', 'Busy', '00:00:05', $mobile, '2026-10-06 09:00:00']]);
        $this->assertSame(1, $again->stats['Virtual']['updated']);
        $this->assertSame(1, Enquiry::withoutGlobalScopes()->where('mobile', $mobile)->count(), 'updated, not duplicated');
        $this->assertSame('Busy', Enquiry::withoutGlobalScopes()->where('mobile', $mobile)->value('call_status'));
    }

    public function test_long_rows_are_formatted_and_a_broken_rule_is_saved_with_a_warning(): void
    {
        $mobile = '9'.random_int(100000000, 999999999);
        $enquiryNo = 'ZQ-ENQ-'.random_int(10000, 99999);

        $log = $this->import([], ['Long' => [
            ['Enquiry Number', 'Customer Name', 'Customer Phone', 'Customer Email'],
            [$enquiryNo, 'RAVI   kumar', $mobile, 'not-an-email'],
        ]]);

        $stats = $log->stats['Long'];
        $this->assertSame(1, $stats['inserted']);
        $this->assertSame(1, $stats['warnings']);
        $this->assertStringStartsWith('Row 2: email:', $stats['warning_list'][0]);
        $this->assertStringNotContainsString('not-an-email', $stats['warning_list'][0], 'no customer data in the log');

        $enquiry = Enquiry::withoutGlobalScopes()->where('enquiry_no', $enquiryNo)->firstOrFail();
        $this->assertSame(['Ravi Kumar', 'not-an-email', 'LONG'], [$enquiry->name, $enquiry->email, $enquiry->origin], 'formatted, and never rejected');
    }

    public function test_booking_sheet_rows_are_written(): void
    {
        $number = 'ZQ-BK-'.random_int(10000, 99999);
        $sheet = ['Total Booking' => [
            ['Booking Number', 'Booking Date', 'Booking Status', 'OEM Model Code', 'Booking Customer Code', 'Booking Customer Name', 'Booking Customer Address'],
            [$number, '2026-10-01', 'Open', 'OEM1', 'C-1', 'asha devi', 'Main Road'],
        ]];

        $log = $this->import([], $sheet);

        $this->assertSame(1, $log->stats['Total Booking']['inserted']);
        $row = OtfBooking::withoutGlobalScopes()->where('booking_number', $number)->firstOrFail();
        $this->assertSame(['Asha Devi', '2026-10-01'], [$row->customer_name, substr((string) $row->booking_date, 0, 10)]);

        $sheet['Total Booking'][1][2] = 'Cancelled';
        $this->assertSame(1, $this->import([], $sheet)->stats['Total Booking']['updated']);
        $this->assertSame('Cancelled', OtfBooking::withoutGlobalScopes()->where('booking_number', $number)->value('status'));
    }

    /** DEC-296 (owner 20-11): the Live Booking sheet empties its table and adds every row of the sheet. */
    public function test_live_booking_sheet_replaces_the_live_list(): void
    {
        if (! Schema::hasTable('xlr8_crm_live_booking')) {
            $this->markTestSkipped('The DEC-296 migration has not run on the test database.');
        }
        $number = 'ZQ-LB-'.random_int(10000, 99999);
        $header = ['Booking Number', 'Booking Date', 'Booking Status', 'OEM Model Code', 'Booking Customer Code', 'Booking Customer Name', 'Booking Customer Address'];
        $first = $this->import([], ['Live Booking' => [$header, [$number.'A', '2026-10-01', 'Booked', 'OEM1', 'C-1', 'asha devi', 'Main Road'], [$number.'B', '2026-10-02', 'Allotted', 'OEM1', 'C-2', 'ravi', 'Main Road']]]);
        $this->assertSame(2, $first->stats['Live Booking']['inserted']);

        $second = $this->import([], ['Live Booking' => [$header, [$number.'B', '2026-10-02', 'Allotted', 'OEM1', 'C-2', 'ravi', 'Main Road']]]);
        $this->assertSame(1, $second->stats['Live Booking']['inserted']);
        $this->assertGreaterThanOrEqual(2, $second->stats['Live Booking']['cleared'], 'the earlier list is removed first');
        $this->assertSame([$number.'B'], OtfLiveBooking::withoutGlobalScopes()->where('booking_number', 'like', $number.'%')->pluck('booking_number')->all());
        $this->assertSame(0, OtfBooking::withoutGlobalScopes()->where('booking_number', 'like', $number.'%')->count(), 'the total bookings are not touched');
    }

    public function test_test_drive_stage_codes_are_stored_as_the_screen_labels(): void
    {
        $no = 'ZQ-TD-'.random_int(10000, 99999);
        $log = $this->import([], ['Test Drive' => [
            ['Test Drive Number', 'Enquiry Number', 'Stage', 'Customer Name', 'Customer Phone'],
            [$no.'-A', 'ENQ-1', 'Test Drive In Progress', 'asha devi', '9800000001'],
            [$no.'-B', 'ENQ-1', 'Auto Cancelled By System', 'asha devi', '9800000001'],
        ]]);

        $this->assertArrayNotHasKey('warnings', $log->stats['Test Drive'], 'DEC-181: a mapped stage is valid');
        $rows = TestDrive::withoutGlobalScopes()->where('test_drive_no', 'like', $no.'%')->orderBy('test_drive_no')->get();
        $this->assertSame([['Scheduled', 1], ['Cancelled', 3]], $rows->map(fn ($r) => [$r->stage, (int) $r->is_active])->all());
    }
}
