<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * BUG-055: during admin requests auth()/@can/Gate must resolve the backpack-authenticated user,
 * and Spatie permissions (guard `web`) must keep working after the default guard switches.
 */
class AdminAuthGuardTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(array_merge((array) config('backpack.base.web_middleware', 'web'), (array) config('backpack.base.middleware_key', 'admin')))
            ->get('admin/__guard-probe', fn () => response()->json([
                'auth_id' => auth()->id(),
                'gate' => Gate::allows('utl.docs.vw'),
                'backpack_can' => backpack_user()->can('utl.docs.vw'),
            ]));
    }

    public function test_admin_requests_resolve_the_backpack_user_for_auth_and_gate(): void
    {
        // DEC-218: no designation holds utl.docs.vw any more — the test gives it to its own user
        $user = User::create(['username' => 'guard_'.uniqid(), 'password' => bcrypt('password'), 'user_type' => 'Emp', 'is_active' => 1]);
        $user->givePermissionTo('utl.docs.vw');

        $this->actingAs($user, 'backpack')
            ->get('/admin/__guard-probe')
            ->assertOk()
            ->assertExactJson(['auth_id' => $user->id, 'gate' => true, 'backpack_can' => true]);
    }
}
