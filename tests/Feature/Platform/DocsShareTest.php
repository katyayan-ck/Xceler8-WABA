<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Models\Utilities\Docs\DocFolder;
use App\Models\Utilities\Docs\DocShare;
use App\Models\Utilities\Docs\Document;
use App\Models\Utilities\Noty\Notification;
use App\Services\Platform\Docs\DocFolderService;
use App\Services\Platform\Docs\DocShareService;
use App\Services\Platform\Docs\DocsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Platform\Concerns\PlatformFixtures;
use Tests\TestCase;

/**
 * DEC-225 (My Docs phase 2): personal files stay private; shares of a file, a folder (and everything below it) or a
 * pack give VIEW (preview only — no download, DEC-224 #1), DOWNLOAD, EDIT or MANAGE, to people or a designation, until
 * a date; only MANAGE shares; the shared user is told; the screen's share endpoints.
 */
class DocsShareTest extends TestCase
{
    use DatabaseTransactions;
    use PlatformFixtures;

    private DocsService $docs;

    private DocFolderService $folders;

    private DocShareService $shares;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->docs = app(DocsService::class);
        $this->folders = app(DocFolderService::class);
        $this->shares = app(DocShareService::class);
    }

    /** @return array{0: User, 1: User} two staff users with docs access and different designations */
    private function staff(): array
    {
        [$a, $b] = $this->staffWithDesignations(2)->map(fn ($row) => User::query()->findOrFail($row->id))->all();
        foreach ([$a, $b] as $user) {
            $user->givePermissionTo(['utl.docs.vw', 'utl.docs.upload']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return [$a->fresh(), $b->fresh()];
    }

    private function upload(User $owner, array $meta = []): Document
    {
        $this->actingAs($owner, 'backpack');
        $result = $this->docs->attach(null, UploadedFile::fake()->create(($meta['title'] ?? 'file').'.pdf', 10, 'application/pdf'), 'docs', $meta, $owner->id);
        $this->assertTrue($result->ok, (string) $result->message);

        return Document::query()->findOrFail($result->get('id'));
    }

    public function test_personal_files_are_private_until_shared_and_view_only_previews(): void
    {
        [$a, $b] = $this->staff();
        $folder = $this->folders->create($a->id, 'Private')->get('id');
        $doc = $this->upload($a, ['title' => 'Salary', 'folder_id' => $folder]);
        $loose = $this->upload($a, ['title' => 'Loose note']);

        $this->assertNull($this->docs->level($doc->id, $b->id));
        $this->assertNull($this->docs->level($loose->id, $b->id), 'unfiled with no library path = personal');
        $this->assertNotContains($doc->id, collect($this->folders->contents($b->id, ['view' => 'all'])['items'])->pluck('id'));

        $this->assertTrue($this->shares->share($a->id, 'DOCUMENT', $doc->id, ['grantee_type' => 'USER', 'user_ids' => [$b->id], 'level' => 'VIEW'])->ok);
        $this->assertSame('VIEW', $this->docs->level($doc->id, $b->id));
        $item = collect($this->folders->contents($b->id, ['view' => 'shared'])['items'])->firstWhere('id', $doc->id);
        $this->assertNotNull($item);
        $this->assertNull($item['download_url'], 'View previews only (DEC-224 #1)');
        $this->assertSame('EMPTY', $this->docs->zipDocuments($b->id, [$doc->id])->code);

        $this->actingAs($b, 'backpack');
        $this->get(route('utils.docs.download', ['id' => $doc->id]))->assertForbidden();
        $this->get(route('utils.docs.download', ['id' => $doc->id, 'inline' => 1]))->assertOk();
    }

    public function test_a_folder_share_reaches_everything_below_it_and_edit_lets_files_in(): void
    {
        [$a, $b] = $this->staff();
        $top = $this->folders->create($a->id, 'Team')->get('id');
        $child = $this->folders->create($a->id, 'Policies', $top)->get('id');
        $doc = $this->upload($a, ['title' => 'Leave policy', 'folder_id' => $child]);

        $this->shares->share($a->id, 'FOLDER', $top, ['grantee_type' => 'USER', 'user_ids' => [$b->id], 'level' => 'EDIT']);

        $tree = collect($this->folders->tree($b->id))->keyBy('id');
        $this->assertTrue($tree[$top]['shared']);
        $this->assertNull($tree[$top]['parent_id']);
        $this->assertTrue($tree[$child]['can_file']);
        $this->assertFalse($tree[$child]['can_manage']);
        $this->assertSame('EDIT', $this->docs->level($doc->id, $b->id));
        $this->assertTrue($this->docs->updateDetails($doc->id, ['reference_no' => 'HR-1'], $b->id)->ok);
        $this->assertSame('FORBIDDEN', $this->docs->delete($doc->id, $b->id)->code, 'deleting needs MANAGE');
        $this->assertTrue($this->folders->canFileInto($child, $b->id));
        $this->assertSame('FORBIDDEN', $this->shares->share($b->id, 'FOLDER', $top, ['grantee_type' => 'USER', 'user_ids' => [$a->id], 'level' => 'VIEW'])->code, 'only MANAGE shares');
    }

    public function test_designation_shares_end_dates_and_revoking(): void
    {
        [$a, $b] = $this->staff();
        $doc = $this->upload($a, ['title' => 'Price circular']);
        $b->loadMissing('employee');
        $code = (string) $b->employee->designation_code;

        $this->assertSame('INVALID', $this->shares->share($a->id, 'DOCUMENT', $doc->id, ['grantee_type' => 'DESIGNATION', 'code' => $code, 'level' => 'DOWNLOAD', 'until' => now()->subDay()->toDateString()])->code);
        $this->assertTrue($this->shares->share($a->id, 'DOCUMENT', $doc->id, ['grantee_type' => 'DESIGNATION', 'code' => $code, 'level' => 'DOWNLOAD', 'until' => now()->toDateString()])->ok);
        $this->assertSame('DOWNLOAD', $this->docs->level($doc->id, $b->id));

        $share = DocShare::query()->where('target_type', 'DOCUMENT')->where('target_id', $doc->id)->firstOrFail();
        $share->update(['until' => now()->subDay()->toDateString()]);
        $this->assertNull($this->docs->level($doc->id, $b->id), 'a lapsed share gives nothing');

        $this->assertTrue($this->shares->revoke($a->id, $share->id)->ok);
        $this->assertSoftDeleted($share);
    }

    public function test_a_shared_pack_opens_for_the_other_user(): void
    {
        [$a, $b] = $this->staff();
        $doc = $this->upload($a, ['title' => 'Audit sample']);
        $pack = $this->docs->packFrom($a->id, [$doc->id], null, 'Audit pack')->get('group_id');

        $this->assertSame([], $this->folders->contents($b->id, ['view' => 'pack', 'group_id' => $pack])['items']);
        $this->shares->share($a->id, 'GROUP', $pack, ['grantee_type' => 'USER', 'user_ids' => [$b->id], 'level' => 'DOWNLOAD']);

        $page = $this->folders->contents($b->id, ['view' => 'pack', 'group_id' => $pack]);
        $this->assertSame([$doc->id], collect($page['items'])->pluck('id')->all());
        $this->assertFalse($page['pack']['own']);
        $this->assertContains($pack, collect($this->folders->contents($b->id, ['view' => 'shared'])['packs'])->pluck('id'));
        $this->assertTrue($this->docs->zip($b->id, $pack)->ok);
    }

    public function test_the_share_endpoints_and_the_notice(): void
    {
        [$a, $b] = $this->staff();
        $doc = $this->upload($a, ['title' => 'Fire NOC']);
        $this->actingAs($a, 'backpack');

        $this->postJson(route('utils.docs.shares.store'), ['type' => 'DOCUMENT', 'id' => $doc->id, 'grantee_type' => 'USER', 'user_ids' => [$b->id], 'level' => 'DOWNLOAD'])
            ->assertOk()->assertJsonPath('data.added', 1);
        $this->getJson(route('utils.docs.shares.index', ['type' => 'DOCUMENT', 'id' => $doc->id]))->assertOk()
            ->assertJsonPath('data.shares.0.level', 'DOWNLOAD')->assertJsonStructure(['data' => ['choices' => ['designations', 'departments', 'scopes']]]);
        $this->getJson(route('utils.docs.shares.mine'))->assertOk()->assertJsonPath('shares.0.target.name', 'Fire NOC');
        $this->assertTrue(Notification::query()->where('user_id', $b->id)->where('reference_type', 'DOC')->where('reference_id', $doc->id)->exists());

    }

    public function test_the_shared_user_opens_the_file_but_cannot_stop_the_share(): void
    {
        [$a, $b] = $this->staff();
        $doc = $this->upload($a, ['title' => 'Trade certificate']);
        $this->shares->share($a->id, 'DOCUMENT', $doc->id, ['grantee_type' => 'USER', 'user_ids' => [$b->id], 'level' => 'DOWNLOAD']);
        $shareId = DocShare::query()->where('target_type', 'DOCUMENT')->where('target_id', $doc->id)->value('id');

        $this->app['auth']->forgetGuards();
        $this->actingAs($b, 'backpack');
        $this->getJson(route('utils.docs.show', $doc->id))->assertOk()->assertJsonPath('item.level', 'DOWNLOAD');
        $this->getJson(route('utils.docs.people', ['q' => '']))->assertOk()->assertJsonStructure(['results']);
        $this->deleteJson(route('utils.docs.shares.destroy', $shareId))->assertStatus(422);
    }

    public function test_company_folder_files_stay_visible_to_docs_viewers(): void
    {
        [$a, $b] = $this->staff();
        $a->givePermissionTo('utl.docs.fldr');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $company = $this->folders->create($a->id, 'Circulars', null, DocFolder::COMPANY)->get('id');
        $doc = $this->upload($a->fresh(), ['title' => 'Holiday list', 'folder_id' => $company]);

        $this->assertSame('DOWNLOAD', $this->docs->level($doc->id, $b->id));
        $this->assertContains($doc->id, collect($this->folders->contents($b->id, ['view' => 'all'])['items'])->pluck('id'));
    }
}
