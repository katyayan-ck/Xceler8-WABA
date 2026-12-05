<?php

namespace Tests\Feature\IAM;

use App\Models\IAM\Module;
use App\Models\IAM\Permission;
use App\Models\IAM\Process;
use App\Models\User;
use App\Services\IAM\PermissionCatalogueService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Permission catalogue (DEC-104): the Permissions screen exports module → process → permission with descriptions, and
 * an edited workbook writes the descriptions back — only descriptions, blanks keep the text, unknown codes are skipped,
 * and only `iam.rbac.mg` may import.
 */
class PermissionCatalogueTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    /** @param list<list<string>> $rows */
    private function upload(array $rows): UploadedFile
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle(PermissionCatalogueService::SHEET)->fromArray(array_merge([PermissionCatalogueService::HEADINGS], $rows));
        $file = $this->files[] = tempnam(sys_get_temp_dir(), 'cat').'.xlsx';
        (new Xlsx($book))->save($file);

        return new UploadedFile($file, 'catalogue.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function superAdmin(): User
    {
        return User::whereHas('roles', fn ($q) => $q->where('name', 'superadmin'))->firstOrFail();
    }

    public function test_the_catalogue_exports_every_permission_with_its_descriptions(): void
    {
        $rows = app(PermissionCatalogueService::class)->rows();
        $this->assertCount(Permission::query()->count(), $rows);
        $booking = collect($rows)->firstWhere(6, 'sls.bkng.kyc');
        $this->assertSame(['SLS', 'BKNG'], [$booking[0], $booking[3]]);
        $this->assertNotSame('', $booking[7], 'every permission has a description (migration default)');

        $this->actingAs($this->superAdmin(), 'backpack')->get(route('iam.permission.catalogue.export'))->assertOk()->assertDownload();
    }

    public function test_an_edited_catalogue_updates_only_the_descriptions(): void
    {
        $kycBefore = Permission::query()->where('name', 'sls.bkng.kyc')->value('description');

        $this->actingAs($this->superAdmin(), 'backpack')->post(route('iam.permission.catalogue.import'), ['file' => $this->upload([
            ['SLS', 'ignored name', 'Selling vehicles', 'BKNG', 'ignored', 'Bookings from token to delivery', 'sls.bkng.vw', 'Open the booking list and a booking'],
            ['SLS', '', '', 'BKNG', '', '', 'sls.bkng.kyc', ''],                       // blank → kept
            ['SLS', '', '', 'BKNG', '', '', 'sls.bkng.no_such_step', 'Nothing'],       // unknown → skipped
        ])])->assertRedirect(route('iam.permission.index'));

        $this->assertSame('Selling vehicles', Module::query()->where('code', 'SLS')->value('description'));
        $this->assertSame('Sales', Module::query()->where('code', 'SLS')->value('name'), 'names are never changed by the import');
        $this->assertSame('Bookings from token to delivery', Process::query()->where('module_code', 'SLS')->where('code', 'BKNG')->value('description'));
        $this->assertSame('Open the booking list and a booking', Permission::query()->where('name', 'sls.bkng.vw')->value('description'));
        $this->assertSame($kycBefore, Permission::query()->where('name', 'sls.bkng.kyc')->value('description'));
        $this->assertDatabaseMissing('xlr8_iam_permissions', ['name' => 'sls.bkng.no_such_step']);
    }

    public function test_import_needs_the_manage_permission(): void
    {
        $user = User::where('is_active', 1)->get()->first(fn (User $u) => ! $u->isSuperAdmin() && ! $u->can('iam.rbac.mg'));
        $this->actingAs($user, 'backpack')
            ->post(route('iam.permission.catalogue.import'), ['file' => $this->upload([])])->assertForbidden();
    }
}
