<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Models\Utilities\Docs\DocFolder;
use App\Models\Utilities\Docs\Document;
use App\Services\Platform\Docs\DocFolderService;
use App\Services\Platform\Docs\DocsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Platform\Concerns\PlatformFixtures;
use Tests\TestCase;

/**
 * DEC-223 / DEC-224 (My Docs, phase 1): the folder rules (personal vs company folders, `utl.docs.fldr`), the branch
 * rewrite on a move, filing files, the visibility of the file lists and smart views, the library paths turned into
 * folders, and the screen's routes for a scoped user.
 */
class DocsFolderTest extends TestCase
{
    use DatabaseTransactions;
    use PlatformFixtures;

    private DocFolderService $folders;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->folders = app(DocFolderService::class);
    }

    /** Two active staff users (not superadmin) holding `utl.docs.vw` / `.upload`; the first also `utl.docs.fldr` when asked. */
    private function staff(bool $firstManagesCompany = false): array
    {
        [$a, $b] = $this->staffWithDesignations(2)->map(fn ($row) => User::query()->findOrFail($row->id))->all();
        foreach ([$a, $b] as $user) {
            $user->givePermissionTo(['utl.docs.vw', 'utl.docs.upload']);
        }
        if ($firstManagesCompany) {
            $a->givePermissionTo('utl.docs.fldr');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return [$a->fresh(), $b->fresh()];
    }

    private function libraryDoc(User $owner, array $meta = []): Document
    {
        $this->actingAs($owner, 'backpack');
        $result = app(DocsService::class)->attach(null, UploadedFile::fake()->create(($meta['title'] ?? 'file').'.pdf', 10, 'application/pdf'), 'docs', $meta, $owner->id);
        $this->assertTrue($result->ok, (string) $result->message);

        return Document::query()->findOrFail($result->get('id'));
    }

    public function test_personal_folders_nest_move_with_their_branch_and_refuse_cycles(): void
    {
        [$a] = $this->staff();
        $top = $this->folders->create($a->id, 'Policies')->get('id');
        $child = $this->folders->create($a->id, 'Insurance', $top)->get('id');
        $grand = $this->folders->create($a->id, '2026', $child)->get('id');
        $other = $this->folders->create($a->id, 'Archive')->get('id');

        $this->assertSame('DUPLICATE', $this->folders->create($a->id, 'policies')->code);
        $this->assertSame('INVALID', $this->folders->move($a->id, $top, $grand)->code, 'a folder cannot move into its own branch');

        $this->assertTrue($this->folders->move($a->id, $child, $other)->ok);
        $moved = DocFolder::query()->findOrFail($grand);
        $this->assertSame("/{$other}/{$child}/{$grand}/", $moved->path);
        $this->assertSame(3, $moved->depth);

        $this->assertSame('NOT_EMPTY', $this->folders->delete($a->id, $other)->code);
        $this->assertTrue($this->folders->delete($a->id, $top)->ok);
    }

    public function test_company_folders_need_the_folder_permission_and_personal_ones_stay_private(): void
    {
        [$manager, $member] = $this->staff(true);

        $this->assertSame('FORBIDDEN', $this->folders->create($member->id, 'Licences', null, DocFolder::COMPANY)->code);
        $company = $this->folders->create($manager->id, 'Licences', null, DocFolder::COMPANY)->get('id');
        $private = $this->folders->create($manager->id, 'My drafts')->get('id');

        $tree = collect($this->folders->tree($member->id))->keyBy('id');
        $this->assertTrue($tree->has($company), 'company folders are seen by every docs viewer');
        $this->assertFalse($tree[$company]['can_manage']);
        $this->assertFalse($tree->has($private), 'personal folders belong to their owner alone');
        $this->assertSame('FORBIDDEN', $this->folders->rename($member->id, $company, 'Renamed')->code);
        $this->assertFalse($this->folders->canFileInto($company, $member->id));
        $this->assertTrue($this->folders->canFileInto($company, $manager->id));
    }

    public function test_only_the_owner_files_a_document_and_lists_show_only_visible_files(): void
    {
        [$a, $b] = $this->staff();
        $folder = $this->folders->create($a->id, 'Contracts')->get('id');
        $doc = $this->libraryDoc($a, ['title' => 'Lease', 'doc_type' => 'Lease agreement']);
        $secret = $this->libraryDoc($a, ['title' => 'Salary sheet']);
        app(DocsService::class)->entitle($secret->id, ['users' => [$a->id]]);

        $this->assertSame('FORBIDDEN', $this->folders->moveDocuments($b->id, [$doc->id], null)->code, 'not the owner');
        $this->assertTrue($this->folders->moveDocuments($a->id, [$doc->id, $secret->id], $folder)->ok);
        $this->assertSame($folder, $doc->fresh()->folder_id);
        $this->assertSame('Lease agreement', $doc->fresh()->doc_type);

        $mine = collect($this->folders->contents($a->id, ['view' => 'folder', 'folder_id' => $folder])['items'])->pluck('id');
        $this->assertEqualsCanonicalizing([$doc->id, $secret->id], $mine->all());
        $all = collect($this->folders->contents($b->id, ['view' => 'all'])['items'])->pluck('id');
        $this->assertNotContains($doc->id, $all, 'a file in a personal folder is private (DEC-225)');
        $this->assertNotContains($secret->id, $all, 'entitled to its owner only');
    }

    public function test_expiry_views_and_states(): void
    {
        [$a] = $this->staff();
        $due = $this->libraryDoc($a, ['title' => 'Fire NOC', 'expiry_date' => now()->addDays(5)->toDateString()]);
        $expired = $this->libraryDoc($a, ['title' => 'Trade certificate', 'expiry_date' => now()->subDays(2)->toDateString()]);
        $valid = $this->libraryDoc($a, ['title' => 'Lease', 'expiry_date' => now()->addYear()->toDateString()]);

        $expiring = collect($this->folders->contents($a->id, ['view' => 'expiring'])['items'])->keyBy('id');
        $this->assertTrue($expiring->has($due->id));
        $this->assertFalse($expiring->has($valid->id));
        $this->assertSame(['status' => 'DUE', 'days_left' => 5], $expiring[$due->id]['expiry']);

        $gone = collect($this->folders->contents($a->id, ['view' => 'expired'])['items'])->keyBy('id');
        $this->assertSame('EXPIRED', $gone[$expired->id]['expiry']['status']);
        $this->assertGreaterThanOrEqual(1, $this->folders->counts($a->id)['expiring']);
    }

    public function test_library_paths_become_company_folders_once(): void
    {
        [$a] = $this->staff();
        $doc = $this->libraryDoc($a, ['title' => 'GST certificate', 'path_entity' => 'BMPL-T', 'path_location' => 'Jaipur-T', 'path_category' => 'Tax-T']);

        $first = $this->folders->fromLibraryPaths();
        $this->assertGreaterThanOrEqual(3, $first['folders']);
        $folder = DocFolder::query()->findOrFail($doc->fresh()->folder_id);
        $this->assertSame('Tax-T', $folder->name);
        $this->assertSame(DocFolder::COMPANY, $folder->kind);
        $this->assertSame(3, $folder->depth);

        $this->assertSame(['folders' => 0, 'documents' => 0], $this->folders->fromLibraryPaths(), 'idempotent');
    }

    public function test_the_screen_and_its_endpoints_for_a_scoped_user(): void
    {
        [$a] = $this->staff();
        $this->actingAs($a, 'backpack');

        $this->get(route('utils.docs.index'))->assertOk()->assertSee('xl-docs', false);
        $folder = $this->postJson(route('utils.docs.folders.store'), ['name' => 'Receipts'])->assertOk()->json('data.id');
        $this->getJson(route('utils.docs.tree'))->assertOk()->assertJsonPath('ok', true)->assertJsonFragment(['name' => 'Receipts']);

        $this->post(route('utils.docs.store'), [
            'file' => UploadedFile::fake()->create('policy.pdf', 10, 'application/pdf'),
            'folder_id' => $folder, 'doc_type' => 'Insurance policy', 'expiry_date' => now()->addDays(20)->toDateString(),
        ], ['Accept' => 'application/json'])->assertOk();

        $items = $this->getJson(route('utils.docs.items', ['view' => 'folder', 'folder_id' => $folder]))->assertOk()->json('items');
        $this->assertCount(1, $items);
        $this->assertSame('Insurance policy', $items[0]['doc_type']);
        $this->assertTrue($items[0]['can_edit']);

        $this->putJson(route('utils.docs.update', $items[0]['id']), ['reference_no' => 'POL-1'])->assertOk()->assertJsonPath('data.reference_no', 'POL-1');
        $this->postJson(route('utils.docs.pack'), ['ids' => [$items[0]['id']], 'name' => 'Audit pack'])->assertOk()->assertJsonPath('data.added', 1);
    }

    public function test_the_screen_renders_for_the_superadmin_with_company_folders(): void
    {
        $this->actingAs($this->superAdmin(), 'backpack');

        $this->get(route('utils.docs.index'))->assertOk()->assertSee('value="COMPANY"', false);
        $this->getJson(route('utils.docs.items', ['view' => 'expiring']))->assertOk()->assertJsonPath('ok', true);
    }

    public function test_a_visitor_who_is_not_signed_in_is_sent_to_log_in(): void
    {
        // DEC-226: every signed-in user holds utl.docs.vw, so the only refusal left is for the signed-out
        $this->get(route('utils.docs.index'))->assertRedirect();
        $this->getJson(route('utils.docs.items'))->assertUnauthorized();
    }
}
