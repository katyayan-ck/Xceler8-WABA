<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Lite edition (DEC-120): no developer-guide site (Laradocs) or API docs (l5-swagger), and the user menu holds only My
 * account, My communications and Logout.
 */
class DevDocsLinksTest extends TestCase
{
    use DatabaseTransactions;

    private function superAdmin(): User
    {
        return User::whereHas('roles', fn ($q) => $q->where('name', 'superadmin'))->firstOrFail();
    }

    public function test_the_developer_guide_and_api_doc_pages_do_not_exist(): void
    {
        $this->actingAs($this->superAdmin(), 'backpack');

        $this->get('/docs')->assertNotFound();
        $this->get('/api/v1/documentation')->assertNotFound();
    }

    public function test_the_lite_user_menu_has_only_account_communications_and_logout(): void
    {
        $response = $this->actingAs($this->superAdmin(), 'backpack')->get('/admin/dashboard')->assertOk();

        $response->assertSee(route('backpack.account.info'), false)
            ->assertSee(route('utils.mycomms.index', ['box' => 'inbox']), false)
            ->assertSee(backpack_url('logout'), false)
            ->assertDontSee('Developer guides')
            ->assertDontSee('API docs')
            ->assertDontSee('xl-theme-settings', false)
            ->assertDontSee('data-xl-help-open', false)
            ->assertDontSee('My tasks')
            ->assertDontSee('My documents');
    }
}
