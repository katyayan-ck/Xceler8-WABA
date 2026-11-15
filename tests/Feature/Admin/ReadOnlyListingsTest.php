<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * To-do 1.23 (lite, owner 10-10): every listing is a read-only paginated grid — no Excel / PDF export, no row or page
 * actions — and the User / Designation write screens are gone.
 */
class ReadOnlyListingsTest extends TestCase
{
    use DatabaseTransactions;

    private const LISTS = [
        'org/branch', 'org/location', 'org/department', 'org/division', 'org/designation', 'org/user',
        'vehicle/sub-segment', 'vehicle/model', 'vehicle/variant',
        'sales/enquiry-filter',   // the three Sales → Enquiry lists keep the main app's toolbar (owner 16-11): DemoEnquiryScreensTest
    ];

    public function test_every_listing_renders_without_export_or_actions(): void
    {
        $this->actingAs(User::role('superadmin')->firstOrFail(), 'backpack');

        foreach (self::LISTS as $uri) {
            $html = $this->get(backpack_url($uri))->assertOk()->getContent();

            foreach (['exportCsv', 'exportPdf', 'xlsx.full.min.js', 'jspdf', 'class="xl-row-actions"', 'data-xl-action=', 'XL.rowAction(', '/create"'] as $needle) {
                $this->assertStringNotContainsString($needle, $html, "{$uri} still has {$needle}");
            }
            $this->assertStringContainsString('pagination', $html, "{$uri} is paginated");
        }
    }

    public function test_user_and_designation_write_routes_are_gone(): void
    {
        $this->actingAs(User::role('superadmin')->firstOrFail(), 'backpack');
        $user = User::firstOrFail();

        $this->get(backpack_url('org/user/create'))->assertRedirect(backpack_url('org/user'));
        $this->get(backpack_url('org/designation/1/edit'))->assertRedirect(backpack_url('org/designation'));
        $this->post(backpack_url('org/user'), ['username' => 'x'])->assertStatus(405);
        $this->get(backpack_url("org/user/{$user->id}/show"))->assertNotFound();
        $this->get(backpack_url('org/user/export'))->assertNotFound();
        $this->post(backpack_url("org/user/{$user->id}/suspend"))->assertNotFound();
        $this->put(backpack_url('org/designation/1/permissions'))->assertNotFound();
    }

    public function test_the_lists_stay_gated_for_a_user_without_the_view_permission(): void
    {
        $nobody = User::create(['username' => 'ro_none_'.uniqid(), 'password' => bcrypt('x'), 'user_type' => 'Emp', 'is_active' => 1]);
        $this->actingAs($nobody, 'backpack');

        $this->get(backpack_url('org/user'))->assertForbidden();
        $this->get(backpack_url('org/designation'))->assertForbidden();
        $this->get(backpack_url('vehicle/variant'))->assertForbidden();
    }
}
