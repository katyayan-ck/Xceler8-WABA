<?php

namespace Tests\Feature\Org;

use App\Models\Admin\Department;
use App\Models\Admin\Designation;
use App\Models\Admin\Employee;
use App\Models\Admin\EmployeeHistory;
use App\Models\Admin\Person;
use App\Models\Admin\PersonContact;
use App\Models\Admin\Vertical;
use App\Models\User;
use App\Services\Org\BranchService;
use App\Services\Org\LocationService;
use App\Services\Org\UsersWorkbook\UserRowService;
use App\Services\Org\UsersWorkbook\UsersWorkbookColumns;
use App\Services\Org\UsersWorkbook\UsersWorkbookService;
use App\Services\Utils\SynonymService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * The DEC-089 users workbook (W10): one row → person, employee, login, role, scopes and history through the entity
 * services; blank keeps, NONE clears (primary only), ALL = unrestricted; add-on locations limited to the primary /
 * add-on branches; masked Aadhaar keeps the stored number; an unchanged export re-imports as a no-op.
 */
class UsersWorkbookTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<string, string> */
    private array $org;

    protected function setUp(): void
    {
        parent::setUp();
        $tag = strtoupper(substr(uniqid(), -4));
        foreach (['main' => 'WM', 'addon' => 'WA', 'third' => 'WT'] as $key => $prefix) {
            app(BranchService::class)->create(['code' => $prefix.$tag, 'name' => "Workbook {$key}", 'is_active' => true]);
        }
        app(LocationService::class)->create(['code' => "WX{$tag}", 'name' => 'Addon second site', 'branch_code' => "WA{$tag}", 'is_active' => true]);

        $this->org = [
            'branch' => "WM{$tag}", 'addon' => "WA{$tag}", 'third' => "WT{$tag}", 'addon_site' => "WX{$tag}",
            'department' => (string) Department::withoutGlobalScopes()->toBase()->where('is_active', 1)->whereNull('deleted_at')->value('code'),
            'vertical' => (string) Vertical::withoutGlobalScopes()->toBase()->where('is_active', 1)->whereNull('deleted_at')->value('code'),
            'designation' => (string) Designation::withoutGlobalScopes()->toBase()->where('is_active', 1)->where('name', '!=', 'superadmin')->value('code'),
        ];
    }

    /** @return array<string, string|null> */
    private function row(array $overrides = []): array
    {
        do {
            $code = 'BMPL-9'.random_int(100, 999);
        } while (Employee::withoutGlobalScopes()->toBase()->where('code', $code)->exists());

        return array_merge([
            'emp_code' => $code, 'name' => 'Workbook Tester', 'personal_mobile' => '98'.random_int(10000000, 99999999),
            'primary_branch' => $this->org['branch'], 'primary_department' => $this->org['department'],
            'designation' => $this->org['designation'], 'vertical' => $this->org['vertical'],
        ], $overrides);
    }

    /** @return array<string, list<string>> */
    private function scopes(string $empCode): array
    {
        $user = User::where('emp_code', $empCode)->firstOrFail();
        $scopes = $user->getAllScopes();
        foreach ($scopes as &$codes) {
            sort($codes);
        }

        return $scopes;
    }

    private function history(string $empCode): int
    {
        return EmployeeHistory::withoutGlobalScopes()->toBase()->where('emp_code', $empCode)->count();
    }

    public function test_a_new_row_creates_the_user_with_primary_plus_add_on_scopes_and_history(): void
    {
        $row = $this->row(['addon_branch' => $this->org['addon'], 'addon_location' => $this->org['addon_site']]);

        $result = app(UserRowService::class)->save($row);

        $this->assertSame('created', $result['status'], implode('; ', $result['messages']));
        $employee = Employee::withoutGlobalScopes()->toBase()->where('code', $row['emp_code'])->first();
        $this->assertSame([$this->org['branch'], $this->org['branch'], $this->org['vertical']], [$employee->primary_branch_code, $employee->primary_loc_code, $employee->vertical_code]);
        $scopes = $this->scopes($row['emp_code']);
        $expected = [$this->org['addon'], $this->org['branch']];
        sort($expected);
        $this->assertSame($expected, $scopes['branch']);
        $this->assertContains($this->org['addon_site'], $scopes['location']);
        $this->assertArrayNotHasKey('segment', $scopes, 'a blank vehicle scope on create is unrestricted');
        $this->assertTrue(User::where('emp_code', $row['emp_code'])->first()->hasRole(Designation::withoutGlobalScopes()->toBase()->where('code', $this->org['designation'])->value('name')));
        $this->assertSame(1, $this->history($row['emp_code']));
    }

    public function test_blank_keeps_none_leaves_the_primary_and_all_is_unrestricted(): void
    {
        $row = $this->row(['addon_branch' => $this->org['addon']]);
        app(UserRowService::class)->save($row);
        $code = $row['emp_code'];

        app(UserRowService::class)->save(['emp_code' => $code, 'addon_branch' => '']);
        $this->assertCount(2, $this->scopes($code)['branch'], 'blank keeps the add-ons');

        app(UserRowService::class)->save(['emp_code' => $code, 'addon_branch' => 'NONE']);
        $this->assertSame([$this->org['branch']], $this->scopes($code)['branch']);

        app(UserRowService::class)->save(['emp_code' => $code, 'addon_branch' => 'ALL']);
        $this->assertArrayNotHasKey('branch', $this->scopes($code));
        $this->assertSame(3, $this->history($code), 'each scope change is kept in the history');
    }

    /** DEC-153: a cell may hold a registered synonym ("SJN") or the master's name instead of the code. */
    public function test_synonyms_and_master_names_resolve_to_codes(): void
    {
        $alias = 'ZQ'.substr($this->org['branch'], -4);
        app(SynonymService::class)->setSynonym('Branch', $this->org['branch'], $alias);

        $result = app(UserRowService::class)->save($row = $this->row(['primary_branch' => $alias, 'addon_branch' => 'workbook addon']));
        app(SynonymService::class)->forgetCache('Branch');   // the row is rolled back; drop its cached map too

        $this->assertSame('created', $result['status'], implode('; ', $result['messages']));
        $this->assertSame($this->org['branch'], Employee::withoutGlobalScopes()->toBase()->where('code', $row['emp_code'])->value('primary_branch_code'));
        $expected = [$this->org['addon'], $this->org['branch']];
        sort($expected);
        $this->assertSame($expected, $this->scopes($row['emp_code'])['branch']);
    }

    /** Labelled cells ("CODE : Name", and the other workbooks' "CODE — Name") read as their codes, multi-value cells too. */
    public function test_code_name_labels_read_as_codes(): void
    {
        $row = $this->row([
            'primary_branch' => $this->org['branch'].' : Workbook main',
            'primary_department' => $this->org['department'].' : Some department',
            'designation' => $this->org['designation'].' — Some designation',
            'vertical' => $this->org['vertical'].' : Some vertical',
            'addon_branch' => $this->org['addon'].' : Workbook addon, '.$this->org['third'].' — Workbook third',
        ]);

        $result = app(UserRowService::class)->save($row);

        $this->assertSame('created', $result['status'], implode('; ', $result['messages']));
        $employee = Employee::withoutGlobalScopes()->toBase()->where('code', $row['emp_code'])->first();
        $this->assertSame([$this->org['branch'], $this->org['department'], $this->org['designation'], $this->org['vertical']],
            [$employee->primary_branch_code, $employee->primary_dept_code, $employee->designation_code, $employee->vertical_code]);
        $expected = [$this->org['addon'], $this->org['branch'], $this->org['third']];
        sort($expected);
        $this->assertSame($expected, $this->scopes($row['emp_code'])['branch']);
    }

    /** BUG-291: NONE (what the bulk screen sends for an emptied cell) clears an optional value; blank keeps it. */
    public function test_none_clears_optional_values_and_blank_keeps_them(): void
    {
        $row = $this->row([
            'official_mobile' => '97'.random_int(10000000, 99999999), 'official_email' => 'off'.random_int(1000, 9999).'@example.com',
            'personal_email' => 'own'.random_int(1000, 9999).'@example.com', 'aadhaar' => '5678 9012 3456', 'mile_id' => 'MILE'.random_int(100, 999),
        ]);
        $this->assertSame('created', app(UserRowService::class)->save($row)['status']);
        $employee = fn () => Employee::withoutGlobalScopes()->where('code', $row['emp_code'])->first();
        $personCode = (string) $employee()->person_code;
        $slots = fn () => PersonContact::query()->where('person_code', $personCode)->get()
            ->map(fn (PersonContact $c) => $c->data_type.'/'.$c->contact_type)->sort()->values()->all();
        $this->assertSame(['Email/Alternate', 'Email/Primary', 'Mobile/Office', 'Mobile/Primary'], $slots());

        $blank = app(UserRowService::class)->save(['emp_code' => $row['emp_code'], 'official_mobile' => '', 'official_email' => '', 'personal_email' => '', 'aadhaar' => '', 'mile_id' => '']);
        $this->assertSame('updated', $blank['status']);
        $this->assertCount(4, $slots(), 'blank keeps every contact');

        $cleared = app(UserRowService::class)->save(['emp_code' => $row['emp_code'], 'official_mobile' => 'NONE', 'official_email' => 'NONE', 'personal_email' => 'none', 'aadhaar' => 'NONE', 'mile_id' => 'NONE']);
        $this->assertSame('updated', $cleared['status'], implode('; ', $cleared['messages']));
        $this->assertSame(['Mobile/Primary'], $slots(), 'the cleared contacts are deleted, the personal mobile stays');
        $this->assertNull(Person::withoutGlobalScopes()->where('person_code', $personCode)->value('aadhaar_no'));
        $this->assertNull($employee()->mile_id);

        $refused = app(UserRowService::class)->save(['emp_code' => $row['emp_code'], 'name' => 'NONE', 'personal_mobile' => 'NONE']);
        $this->assertSame('failed', $refused['status']);
        $this->assertStringContainsString('cannot be cleared', implode(' ', $refused['messages']));
        $this->assertSame(['Mobile/Primary'], $slots());
    }

    public function test_out_of_rule_values_fail_the_row_and_write_nothing(): void
    {
        $bad = $this->row(['addon_location' => $this->org['addon_site']]);   // its branch is not an add-on
        $result = app(UserRowService::class)->save($bad);

        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString('AddOn Location: '.$this->org['addon_site'], implode(' ', $result['messages']));
        $this->assertFalse(Employee::withoutGlobalScopes()->toBase()->where('code', $bad['emp_code'])->exists());

        $result = app(UserRowService::class)->save($this->row(['primary_branch' => 'ALL', 'vertical' => 'NONE']));
        $this->assertSame('failed', $result['status']);
        $this->assertCount(2, $result['messages']);
    }

    public function test_a_masked_aadhaar_keeps_the_stored_number_and_a_full_one_replaces_it(): void
    {
        $row = $this->row(['aadhaar' => '2345 6789 0123']);
        app(UserRowService::class)->save($row);
        // DEC-216 / D-10: the column holds ciphertext — read the number through the model (decrypted)
        $person = fn () => Person::withoutGlobalScopes()->where('person_code', Employee::withoutGlobalScopes()->toBase()->where('code', $row['emp_code'])->value('person_code'))->first()?->aadhaar_no;
        $this->assertSame('234567890123', $person());

        app(UserRowService::class)->save(['emp_code' => $row['emp_code'], 'aadhaar' => 'XXXXXXXX0123']);
        $this->assertSame('234567890123', $person());

        app(UserRowService::class)->save(['emp_code' => $row['emp_code'], 'aadhaar' => '345678901234']);
        $this->assertSame('345678901234', $person());
    }

    public function test_the_export_has_the_owner_headers_and_re_imports_without_changes(): void
    {
        $row = $this->row(['addon_branch' => $this->org['addon'], 'aadhaar' => '456789012345']);
        app(UserRowService::class)->save($row);
        $path = tempnam(sys_get_temp_dir(), 'uw').'.xlsx';

        app(UsersWorkbookService::class)->export($path);

        $book = IOFactory::load($path);
        $sheet = $book->getSheetByName(UsersWorkbookColumns::SHEET);
        $headers = UsersWorkbookColumns::workbookHeaders();
        $this->assertSame(array_values($headers), $sheet->rangeToArray('A1:'.Coordinate::stringFromColumnIndex(count($headers)).'1')[0]);
        $this->assertNotNull($book->getSheetByName(UsersWorkbookColumns::LISTS_SHEET));
        $this->assertNotContains('456789012345', array_merge(...$sheet->toArray()), 'Aadhaar is masked');
        // DEC-173: master cells read "CODE : Name"; Emp Code stays the bare key
        $exported = collect($sheet->toArray())->first(fn (array $line) => $line[0] === $row['emp_code']);
        $this->assertSame($this->org['branch'].' : Workbook Main', $exported[8]);
        $this->assertSame($this->org['addon'].' : Workbook Addon', $exported[array_search('addon_branch', array_keys($headers), true)], 'add-ons are still shown (reference only)');
        // to-do 1.50: the exported users' Emp Code is locked, the other columns and the spare rows are not
        $this->assertTrue($sheet->getProtection()->getSheet());
        $this->assertNotSame(Protection::PROTECTION_UNPROTECTED, $sheet->getStyle('A2')->getProtection()->getLocked(), 'Excel locks "inherit" cells');
        $this->assertSame(Protection::PROTECTION_UNPROTECTED, $sheet->getStyle('B2')->getProtection()->getLocked());
        $this->assertSame(Protection::PROTECTION_UNPROTECTED, $sheet->getStyle('A'.(count(array_filter(array_column($sheet->toArray(), 0))) + 1))->getProtection()->getLocked(), 'the first spare row takes a new Emp Code');

        $before = [$this->scopes($row['emp_code']), $this->history($row['emp_code'])];
        $result = app(UsersWorkbookService::class)->import($path);
        @unlink($path);

        $this->assertSame(0, $result['summary']['failed'], implode("\n", array_slice($result['issues'], 0, 5)));
        $this->assertSame($before, [$this->scopes($row['emp_code']), $this->history($row['emp_code'])]);
    }

    /**
     * DEC-187 (owner 19-10): add-on / vehicle-scope columns sit at the end as reference only and are not imported (the
     * bulk screen still changes them); Date of Joining / Birth, Blood Group and Biometric ID are exported and imported.
     */
    public function test_reference_columns_are_not_imported_and_the_extra_info_is(): void
    {
        $row = $this->row(['addon_branch' => $this->org['addon']]);
        app(UserRowService::class)->save($row);
        $path = tempnam(sys_get_temp_dir(), 'uw').'.xlsx';
        app(UsersWorkbookService::class)->export($path);

        $headers = UsersWorkbookColumns::workbookHeaders();
        $keys = array_keys($headers);
        $this->assertSame(UsersWorkbookColumns::REFERENCE_ONLY, array_slice($keys, -count(UsersWorkbookColumns::REFERENCE_ONLY)), 'the reference block ends the row');
        $letter = fn (string $key) => Coordinate::stringFromColumnIndex((int) array_search($key, $keys, true) + 1);

        $book = IOFactory::load($path);
        $sheet = $book->getSheetByName(UsersWorkbookColumns::SHEET);
        $this->assertSame('dd-mm-yyyy', $sheet->getStyle($letter('doj').'2')->getNumberFormat()->getFormatCode(), 'dates stay dates');
        $line = collect($sheet->toArray(null, false, false, true))->search(fn (array $r) => ($r['A'] ?? null) === $row['emp_code']);
        $sheet->setCellValueExplicit($letter('addon_branch').$line, 'NONE', DataType::TYPE_STRING);   // would clear the add-on if imported
        $sheet->setCellValue($letter('doj').$line, ExcelDate::PHPToExcel(Carbon::parse('2021-04-01')));
        $sheet->setCellValueExplicit($letter('dob').$line, '15-08-1990', DataType::TYPE_STRING);   // typed as text
        $sheet->setCellValueExplicit($letter('blood_group').$line, 'b+', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit($letter('biometric_id').$line, 'BIO-77', DataType::TYPE_STRING);
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();

        $result = app(UsersWorkbookService::class)->import($path);
        @unlink($path);

        $this->assertSame(0, $result['summary']['failed'], implode("\n", array_slice($result['issues'], 0, 5)));
        $this->assertContains($this->org['addon'], $this->scopes($row['emp_code'])['branch'], 'the reference column is ignored');
        $employee = Employee::where('code', $row['emp_code'])->firstOrFail();
        $this->assertSame(['2021-04-01', 'B+', 'BIO-77'], [Carbon::parse($employee->getAttribute('joining_date'))->toDateString(), $employee->getAttribute('blood_group'), $employee->getAttribute('biometric_id')]);
        $this->assertSame('1990-08-15', Carbon::parse(Person::where('person_code', $employee->person_code)->value('dob'))->toDateString());

        app(UserRowService::class)->save(['emp_code' => $row['emp_code'], 'addon_branch' => 'NONE']);
        $this->assertNotContains($this->org['addon'], $this->scopes($row['emp_code'])['branch'] ?? [], 'the bulk screen still changes add-ons');
    }

    /**
     * DEC-193: an older template's "DOB (not imported)" / "Blood Group (not imported)" headers are read as the DEC-187
     * columns, and the Emp Codes passed as $except (the seed's superadmins) are left untouched.
     */
    public function test_older_extra_headers_are_read_and_excepted_emp_codes_are_left_out(): void
    {
        $kept = $this->row(['dob' => '15-08-1990', 'blood_group' => 'B Positive']);   // read as B+ (DEC-193)
        $excepted = $this->row();
        $headers = UsersWorkbookColumns::HEADERS + ['dob' => 'DOB (not imported)', 'blood_group' => 'Blood Group (not imported)'];
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle(UsersWorkbookColumns::SHEET);
        // DEC-199: two blank rows above the header — the header is still found and rows keep their sheet numbers
        $sheet->fromArray([array_values($headers)], null, 'A3');
        foreach ([$kept, $excepted] as $i => $row) {
            $sheet->fromArray([array_map(fn ($key) => $row[$key] ?? null, array_keys($headers))], null, 'A'.($i + 4));
        }
        $path = tempnam(sys_get_temp_dir(), 'uw').'.xlsx';
        (new Xlsx($book))->save($path);

        $result = app(UsersWorkbookService::class)->import($path, null, [strtolower($excepted['emp_code'])]);
        @unlink($path);

        $this->assertSame(1, $result['summary']['created'], implode("\n", $result['issues']));
        $this->assertFalse(Employee::where('code', $excepted['emp_code'])->exists(), 'an excepted Emp Code is not imported');
        $employee = Employee::where('code', $kept['emp_code'])->firstOrFail();
        $this->assertSame('B+', $employee->getAttribute('blood_group'));
        $this->assertSame('1990-08-15', Carbon::parse(Person::where('person_code', $employee->person_code)->value('dob'))->toDateString());
    }

    /**
     * DEC-289: the owner's workbook — a "User Data" sheet with the new columns, and an HRMS sheet merged by Employee Code
     * (the user sheet wins); the values are stored as given and come back in the export.
     */
    public function test_the_user_data_and_hrms_sheets_capture_the_new_columns(): void
    {
        $row = $this->row(['mile_training_status' => 'Completed', 'mile_training_expiry' => '31-03-2027', 'actual_skill_status' => 'Skilled',
            'expense_rule_approval' => 'BMPL-0001', 'expense_authenticator' => 'Accounts Head']);
        $headers = UsersWorkbookColumns::HEADERS + array_intersect_key(UsersWorkbookColumns::EXTRA, array_flip(['mile_training_status', 'mile_training_expiry', 'actual_skill_status', 'expense_rule_approval', 'expense_authenticator']));
        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle('User Data')
            ->fromArray([array_values($headers), array_map(fn ($key) => $row[$key] ?? null, array_keys($headers))], null, 'A1');
        $book->createSheet()->setTitle('HRMS with Approver')->fromArray([
            ['S No.', 'Employee Code', 'Employee Name', 'CUG Sim Number', 'Employee Type', 'Employee Status', 'Sub Department', 'Office Location', 'Expense Authenticator'],
            [1, $row['emp_code'], 'Workbook Tester', 9876500001, 'Permanent', 'Active', 'Sales Floor', 'Head Office', 'from HRMS'],
        ], null, 'A1');
        $path = tempnam(sys_get_temp_dir(), 'uw').'.xlsx';
        (new Xlsx($book))->save($path);

        $result = app(UsersWorkbookService::class)->import($path);
        @unlink($path);

        $this->assertSame(1, $result['summary']['created'], implode('
', $result['issues']));
        $employee = Employee::where('code', $row['emp_code'])->firstOrFail();
        $this->assertSame(['Completed', '2027-03-31', 'Skilled', 'BMPL-0001', 'Accounts Head'], [
            $employee->mile_training_status, Carbon::parse($employee->mile_training_expiry)->toDateString(), $employee->actual_skill_status,
            $employee->expense_rule_approval, $employee->expense_authenticator,
        ], 'the user sheet wins over the HRMS sheet');
        $this->assertSame(['9876500001', 'Permanent', 'Active', 'Sales Floor', 'Head Office'], [
            $employee->cug_sim_number, $employee->hrms_employee_type, $employee->hrms_employee_status, $employee->sub_department, $employee->office_location,
        ], 'the HRMS sheet fills the rest');

        $export = tempnam(sys_get_temp_dir(), 'uw').'.xlsx';
        app(UsersWorkbookService::class)->export($export);
        $sheet = IOFactory::load($export)->getSheetByName(UsersWorkbookColumns::SHEET);
        @unlink($export);
        $exported = collect($sheet->toArray(null, false, false))->first(fn (array $r) => ($r[0] ?? null) === $row['emp_code']);
        $this->assertContains('Head Office', $exported, 'the export carries the captured values');
    }

    public function test_export_and_template_download_for_a_permitted_user(): void
    {
        $this->actingAs(User::whereHas('roles', fn ($q) => $q->where('name', 'superadmin'))->firstOrFail(), 'backpack');
        $this->get('/admin/org/user/export')->assertOk()->assertDownload();
        $this->get('/admin/org/user/import/template')->assertOk()->assertDownload('users-template.xlsx');
    }

    public function test_export_needs_the_export_permission(): void
    {
        $user = User::where('is_active', 1)->get()->first(fn (User $u) => ! $u->isSuperAdmin() && ! $u->can('org.user.ex'));
        $this->actingAs($user, 'backpack');
        $this->get('/admin/org/user/export')->assertForbidden();
    }
}
