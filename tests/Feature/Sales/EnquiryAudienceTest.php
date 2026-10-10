<?php

namespace Tests\Feature\Sales;

use App\Models\Admin\PinCodes;
use App\Models\CRM\CreFollowup;
use App\Models\CRM\Enquiry;
use App\Models\CRM\EnquiryFilter;
use App\Models\User;
use App\Services\IAM\DataScope\ScopeResolver;
use App\Services\IAM\UserScopeService;
use App\Services\Sales\Enquiry\EnquiryAudienceService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * DEC-123 (lite): the Enquiry Filter page, shared saved filters and EnquiryAudienceService — the audience the WhatsApp
 * campaign module reads in code. Owner 09-10: sls.wcmp.mg manages saved filters, sls.wcmp.broadcast only sees / fetches.
 */
class EnquiryAudienceTest extends TestCase
{
    use DatabaseTransactions;

    private EnquiryAudienceService $audience;

    protected function setUp(): void
    {
        parent::setUp();
        $this->audience = app(EnquiryAudienceService::class);
    }

    /** @param  array<string, mixed>  $attributes */
    private function enquiry(array $attributes): Enquiry
    {
        return Enquiry::withoutDataScope()->create($attributes + [
            'enquiry_no' => 'EN-AUD-'.uniqid(), 'mobile' => '6000000001', 'name' => 'Audience Test', 'is_active' => 1,
            'enquiry_date' => '2026-10-01 10:00:00', 'stage' => 'Enquiry',
        ]);
    }

    private function superAdmin(): User
    {
        return User::role('superadmin')->firstOrFail();
    }

    /** A user holding the given permissions (manager = sls.wcmp.mg, blaster = sls.wcmp.broadcast). */
    private function userWith(string ...$permissions): User
    {
        $user = User::create(['username' => 'aud_'.uniqid(), 'password' => bcrypt('password'), 'user_type' => 'Emp', 'is_active' => 1]);
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        return $user->fresh();
    }

    /** @return list<int> */
    private function ids(array $filters): array
    {
        return array_column($this->audience->rows($this->audience->normalise($filters)), 'enquiry_id');
    }

    public function test_list_filters_lpid_and_the_date_range_narrow_the_result(): void
    {
        $a = $this->enquiry(['district' => 'ZQ-DIST-A', 'cre_likely_purchase_days' => 'ZQ-LP-30', 'enquiry_date' => '2026-09-15 09:00:00']);
        $b = $this->enquiry(['district' => 'ZQ-DIST-B', 'cre_likely_purchase_days' => 'ZQ-LP-60', 'enquiry_date' => '2026-10-05 09:00:00']);

        $this->assertSame([$a->id], $this->ids(['district' => ['ZQ-DIST-A']]));
        $this->assertSame([$b->id], $this->ids(['district' => ['ZQ-DIST-A', 'ZQ-DIST-B'], 'lpid' => ['ZQ-LP-60', 'nothing']]));   // LPID = cre_likely_purchase_days (owner 09-10)
        $this->assertSame([$b->id], $this->ids(['district' => ['ZQ-DIST-A', 'ZQ-DIST-B'], 'enquiry_date' => '2026-10-01 to 2026-10-31']), 'the range picker sends "from to to"');
        $this->assertSame([$b->id], $this->ids(['district' => ['ZQ-DIST-A', 'ZQ-DIST-B'], 'enquiry_date' => ['from' => '2026-10-01', 'to' => '2026-10-31']]));
        $this->assertSame([], $this->audience->normalise(['unknown' => ['x'], 'district' => ['', ' '], 'enquiry_date' => ['from' => '2026-02-30']]));
    }

    public function test_facets_cascade_keep_the_chosen_values_and_count_the_matches(): void
    {
        $this->enquiry(['district' => 'ZQ-CAS-A', 'tehsil' => 'ZQ-T1', 'stage' => 'Enquiry']);
        $this->enquiry(['district' => 'ZQ-CAS-A', 'tehsil' => 'ZQ-T2', 'stage' => 'Lost']);
        $this->enquiry(['district' => 'ZQ-CAS-B', 'tehsil' => 'ZQ-T3', 'stage' => 'Lost']);
        $values = fn (array $facets, string $key) => array_column(array_filter($facets['options'][$key], fn ($o) => str_starts_with($o['value'], 'ZQ-')), 'count', 'value');

        $f = $this->audience->facets($this->audience->normalise(['district' => ['ZQ-CAS-A']]));

        $this->assertSame(2, $f['count']);
        $this->assertSame(['ZQ-T1' => 1, 'ZQ-T2' => 1], $values($f, 'tehsil'), 'the other filters offer only what is left');
        $this->assertSame(['ZQ-CAS-A' => 2, 'ZQ-CAS-B' => 1], $values($f, 'district'), 'a chosen filter still offers its other values');

        $f = $this->audience->facets($this->audience->normalise(['district' => ['ZQ-CAS-A'], 'tehsil' => ['ZQ-T3']]));
        $this->assertSame(0, $f['count']);
        $this->assertSame(['ZQ-T1' => 1, 'ZQ-T2' => 1, 'ZQ-T3' => 0], $values($f, 'tehsil'), 'a chosen value with no match stays listed');
    }

    public function test_the_state_comes_from_the_pincode_and_filters_by_it(): void
    {
        $pin = PinCodes::withoutGlobalScopes()->toBase()->from('bmpl_pincodes as po')
            ->join('bmpl_pincodes as t', 't.id', '=', 'po.parent')->join('bmpl_pincodes as d', 'd.id', '=', 't.parent')
            ->join('bmpl_pincodes as s', 's.id', '=', 'd.parent')
            ->where('po.level', 'POSTOFFICE')->where('s.level', 'STATE')->first(['po.pincode', 's.name']);
        if (! $pin) {
            $this->markTestSkipped('Needs the pincode master in xlrm_testing.');
        }
        $in = $this->enquiry(['district' => 'ZQ-STATE', 'zipcode' => (string) $pin->pincode]);
        $out = $this->enquiry(['district' => 'ZQ-STATE', 'zipcode' => '000000']);

        $rows = $this->audience->rows($this->audience->normalise(['district' => ['ZQ-STATE'], 'state' => [$pin->name]]));

        $this->assertSame([$in->id], array_column($rows, 'enquiry_id'));
        $this->assertSame($pin->name, $rows[0]['state']);
        $this->assertNotContains($out->id, array_column($rows, 'enquiry_id'));
    }

    public function test_a_row_carries_the_customer_and_the_latest_cre(): void
    {
        $admin = $this->superAdmin();
        $e = $this->enquiry(['district' => 'ZQ-CRE', 'name' => 'Ravi', 'email' => 'ravi@example.test', 'mobile' => '6000000009']);
        (new CreFollowup)->forceFill(['x8_enq_no' => (string) $e->id, 'created_by' => $admin->id])->save();

        $row = $this->audience->rows($this->audience->normalise(['district' => ['ZQ-CRE']]))[0];

        $this->assertSame(['Ravi', 'ravi@example.test', '6000000009'], [$row['customer_name'], $row['customer_email'], $row['customer_mobile']]);
        $this->assertSame($admin->display_name, $row['assigned_cre']);
        $this->assertSame('2026-10-01', $row['enquiry_date']);
        $this->assertSame('XENQ-'.$e->id, $row['enquiry_no']);
    }

    public function test_a_saved_filter_is_shared_found_by_id_or_name_and_ignores_the_callers_scope(): void
    {
        $this->enquiry(['district' => 'ZQ-SAVED', 'dealer_branch' => 'CHR']);
        $manager = $this->userWith('sls.wcmp.mg');
        $this->actingAs($manager, 'backpack');
        $this->postJson(route('sales.enquiry-filter.store'), ['name' => 'ZQ campaign', 'filters' => ['district' => ['ZQ-SAVED']]])->assertOk();
        $this->postJson(route('sales.enquiry-filter.store'), ['name' => 'ZQ campaign', 'filters' => ['district' => ['ZQ-SAVED']]])->assertStatus(422);
        $this->postJson(route('sales.enquiry-filter.store'), ['name' => 'ZQ empty', 'filters' => []])->assertStatus(422);
        $saved = EnquiryFilter::query()->where('name', 'ZQ campaign')->firstOrFail();

        // a blaster scoped to another branch does not see the row on the page, but the campaign audience has it
        $viewer = $this->userWith('sls.wcmp.broadcast');
        $this->flushSession();
        $this->actingAs($viewer, 'backpack');
        app(UserScopeService::class)->grant($viewer->id, 'branch', 'BKN');
        app(ScopeResolver::class)->flush();
        $this->postJson(route('sales.enquiry-filter.data'), ['filters' => ['district' => ['ZQ-SAVED']]])->assertOk()->assertJsonPath('total', 0);
        $this->assertSame(1, $this->audience->forSaved($saved->id)['count']);
        $this->assertSame(1, $this->audience->forSaved('ZQ campaign', as: $viewer)['count']);
        $this->assertSame('ZQ campaign', json_decode($this->audience->jsonForSaved('ZQ campaign'), true)['filter']['name']);

        $this->expectException(ModelNotFoundException::class);
        $this->audience->forSaved('no such filter');
    }

    public function test_managers_save_update_and_delete_while_blasters_only_see_and_fetch(): void
    {
        $manager = $this->userWith('sls.wcmp.mg');
        $blaster = $this->userWith('sls.wcmp.broadcast');
        $this->actingAs($manager, 'backpack')->postJson(route('sales.enquiry-filter.store'), ['name' => 'ZQ mine', 'filters' => ['stage' => ['Enquiry']]])->assertOk();
        $id = EnquiryFilter::query()->where('name', 'ZQ mine')->value('id');
        $this->putJson(route('sales.enquiry-filter.update', $id), ['name' => 'ZQ renamed', 'filters' => ['stage' => ['Lost']]])->assertOk();
        $this->assertSame(['stage' => ['Lost']], EnquiryFilter::query()->findOrFail($id)->filters);

        $this->flushSession();
        $this->actingAs($blaster, 'backpack');
        $this->get(route('sales.enquiry-filter.index'))->assertOk()->assertSee('ZQ renamed', false)->assertDontSee('Save as new');
        $this->postJson(route('sales.enquiry-filter.data'), ['filters' => ['stage' => ['Lost']]])->assertOk();
        $this->postJson(route('sales.enquiry-filter.store'), ['name' => 'ZQ nope', 'filters' => ['stage' => ['Lost']]])->assertForbidden();
        $this->putJson(route('sales.enquiry-filter.update', $id), ['name' => 'ZQ nope', 'filters' => ['stage' => ['Lost']]])->assertForbidden();
        $this->deleteJson(route('sales.enquiry-filter.destroy', $id))->assertForbidden();
        $this->assertSame('ZQ renamed', $this->audience->forSaved($id, as: $blaster)['filter']['name']);

        $this->flushSession();
        $this->actingAs($manager, 'backpack')->deleteJson(route('sales.enquiry-filter.destroy', $id))->assertOk();
        $this->assertSoftDeleted('xlr8_crm_enquiry_filters', ['id' => $id]);
    }

    public function test_a_person_without_either_permission_cannot_read_an_audience(): void
    {
        $this->actingAs($this->userWith('sls.wcmp.mg'), 'backpack')
            ->postJson(route('sales.enquiry-filter.store'), ['name' => 'ZQ private', 'filters' => ['stage' => ['Enquiry']]])->assertOk();

        $this->expectException(AuthorizationException::class);
        $this->audience->forSaved('ZQ private', as: $this->userWith('sls.enqr.vw'));
    }

    public function test_the_page_lists_filters_and_needs_the_view_permission(): void
    {
        $this->actingAs($this->superAdmin(), 'backpack')->get(route('sales.enquiry-filter.index'))
            ->assertOk()->assertSee('Enquiry Filter')->assertSee('Financier Name')->assertSee('LPID')->assertSee('Saved filters');

        $this->flushSession();
        // owner 09-10: the one enquiry list — enquiry viewers open it (no save controls); people with none of the three cannot
        $this->actingAs($this->userWith('sls.enqr.vw'), 'backpack')->get(route('sales.enquiry-filter.index'))->assertOk()->assertDontSee('Save as new');
        $this->flushSession();
        $this->actingAs($this->userWith(), 'backpack')->get(route('sales.enquiry-filter.index'))->assertForbidden();
        $this->get(route('sales.enquiry.index'))->assertRedirect(route('sales.enquiry-filter.index'));
    }
}
