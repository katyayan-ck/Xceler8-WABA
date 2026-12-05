<?php

namespace Tests\Feature\Admin\Org;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** DEC-151 #2: each Foundation screen follows its own codes, no longer the shared `org.entity.mg`. */
class FoundationPermissionsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_branch_viewer_opens_branches_only_and_cannot_add(): void
    {
        $user = User::create(['username' => 'fnd_'.uniqid(), 'password' => bcrypt('x'), 'user_type' => 'Emp', 'is_active' => 1]);
        $user->givePermissionTo('org.brch.vw');
        $this->actingAs($user, 'backpack');

        $this->get('/admin/org/branch')->assertOk();
        $this->get('/admin/org/branch/create')->assertForbidden();
        $this->get('/admin/org/location')->assertForbidden();
    }

    public function test_reference_data_managers_kept_every_foundation_screen(): void
    {
        $holder = User::permission('org.entity.mg')->first() ?? $this->markTestSkipped('No user holds org.entity.mg.');

        foreach (['brch', 'locn', 'dept', 'divn', 'desg', 'vert'] as $screen) {
            $this->assertTrue($holder->can("org.{$screen}.vw") && $holder->can("org.{$screen}.dl"), "org.{$screen}.* granted by the migration");
        }
    }
}
