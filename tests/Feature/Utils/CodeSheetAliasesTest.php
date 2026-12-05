<?php

namespace Tests\Feature\Utils;

use App\Jobs\ImportEnquiriesJob;
use App\Models\User;
use App\Models\Vehicle\Pricing\SheetHeader;
use App\Services\Org\UsersWorkbook\UsersWorkbookColumns;
use App\Services\Org\UsersWorkbook\UsersWorkbookService;
use App\Services\Vehicle\Pricing\SheetHeaderRecordService;
use App\Support\Workbook\SheetAliases;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * DEC-215 (finding D-04): the workbooks with code-defined columns (users, accessories, power sheet, foundation masters)
 * accept the other titles the owner registers on Utilities → Workbook headers; their own column titles stay fixed.
 */
class CodeSheetAliasesTest extends TestCase
{
    use DatabaseTransactions;

    private function alias(string $sheet, string $field, string $title): void
    {
        SheetAliases::register();
        $row = SheetHeader::query()->forSheet($sheet)->where('field_code', $field)->firstOrFail();
        app(SheetHeaderRecordService::class)->update($row, ['aliases' => [$title]]);
    }

    private function usersFile(string $empCodeTitle): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle(UsersWorkbookColumns::SHEET);
        $sheet->fromArray([[$empCodeTitle, UsersWorkbookColumns::HEADERS['name']], ['ZZ-0001', 'Test Person']]);
        $path = tempnam(sys_get_temp_dir(), 'usr').'.xlsx';
        (new Xlsx($book))->save($path);

        return $path;
    }

    public function test_the_users_workbook_reads_a_column_under_a_registered_other_title(): void
    {
        $path = $this->usersFile('Employee Code');
        $this->assertSame([], app(UsersWorkbookService::class)->readRows($path), 'unknown title: no header row found');

        $this->alias(SheetAliases::USERS, 'emp_code', 'Employee Code');
        $rows = array_values(app(UsersWorkbookService::class)->readRows($path));

        $this->assertSame('ZZ-0001', $rows[0]['emp_code'] ?? null);
        $this->assertSame('Test Person', $rows[0]['name'] ?? null);
        @unlink($path);
    }

    public function test_an_alias_reads_as_the_import_s_own_title_and_other_cells_stay(): void
    {
        $sheet = 'FOUNDATION_BRANCHES';
        $columns = SheetAliases::catalogue()[$sheet];
        $field = (string) array_key_first($columns);
        $this->alias($sheet, $field, 'ZZ Old Name');

        $this->assertSame([3 => $columns[$field], 4 => 'Something else', 5 => null],
            SheetAliases::apply($sheet, [3 => 'zz old-name*', 4 => 'Something else', 5 => null], $columns));
    }

    public function test_every_enquiry_import_title_is_registered_and_an_alias_reads_as_it(): void
    {
        $code = (string) file_get_contents(app_path('Jobs/ImportEnquiriesJob.php'));
        preg_match_all("/cell\\(\\\$row, \\\$headerMap, '([^']+)'\\)/", $code, $used);
        $registered = array_merge(...array_map('array_values', array_values(ImportEnquiriesJob::registryColumns())));
        $this->assertSame([], array_values(array_diff(array_unique($used[1]), $registered)), 'titles read by the job but missing from SHEET_COLUMNS');

        $this->alias('ENQUIRY_QUICK', 'mobile_phone', 'Customer Mobile');
        $this->assertSame(['Mobile Phone', 'Status'],
            SheetAliases::apply('ENQUIRY_QUICK', ['Customer Mobile', 'Status'], ImportEnquiriesJob::registryColumns()['ENQUIRY_QUICK']));
    }

    public function test_registration_is_idempotent_and_a_code_sheet_title_cannot_be_changed(): void
    {
        SheetAliases::register();
        $this->assertSame(0, SheetAliases::register());

        $row = SheetHeader::query()->forSheet(SheetAliases::POWER_SHEET)->where('field_code', 'max')->firstOrFail();
        $user = User::create(['username' => 'csa_'.uniqid(), 'password' => bcrypt('password'), 'user_type' => 'Emp', 'is_active' => 1]);
        $user->givePermissionTo(['utl.settings.vw', 'utl.settings.mg']);
        $this->app['auth']->guard('backpack')->setUser($user->fresh());
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $this->get(route('utils.workbook-headers.index', ['sheet' => SheetAliases::POWER_SHEET]))->assertOk()->assertSee('set by its import');
        $this->put(route('utils.workbook-headers.update', $row->id), ['label' => 'Limit', 'aliases' => 'Power', 'data_type' => 'string', 'is_active' => 1])->assertSessionHasErrors('label');
        $this->put(route('utils.workbook-headers.update', $row->id), ['label' => $row->label, 'aliases' => 'Power Limit', 'data_type' => 'string', 'is_active' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(['Power Limit'], (array) $row->fresh()->aliases);
    }
}
