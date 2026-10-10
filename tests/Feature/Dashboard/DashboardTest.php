<?php

namespace Tests\Feature\Dashboard;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Lite edition (DEC-120, owner 08-10): the dashboard is one block with the signed-in user's details; no widgets.
 */
class DashboardTest extends TestCase
{
    use DatabaseTransactions;

    private function userWith(array $permissions): User
    {
        $user = User::create(['username' => 'dash_'.uniqid(), 'password' => bcrypt('password'), 'user_type' => 'Emp', 'is_active' => 1]);
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        return $user->fresh();
    }

    public function test_the_dashboard_shows_the_signed_in_users_details_and_no_widgets(): void
    {
        $user = $this->userWith(['sys.dash.vw']);

        $this->actingAs($user, 'backpack')->get(route('backpack.dashboard'))
            ->assertOk()
            ->assertSee($user->username)
            ->assertSee('User type')
            ->assertDontSee('data-widget=', false);
    }

    public function test_the_dashboard_needs_its_permission_and_has_no_widget_endpoint(): void
    {
        $this->actingAs($this->userWith([]), 'backpack')->get(route('backpack.dashboard'))->assertForbidden();
        $this->assertFalse(app('router')->has('dashboard.widget'));
    }
}
