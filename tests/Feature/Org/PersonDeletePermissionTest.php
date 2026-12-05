<?php

namespace Tests\Feature\Org;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** DEC-151 #3: deleting a person needs `org.prsn.dl` (it used create / edit). */
class PersonDeletePermissionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_edit_rights_alone_cannot_delete_a_person(): void
    {
        $user = User::create(['username' => 'prsn_'.uniqid(), 'password' => bcrypt('x'), 'user_type' => 'Emp', 'is_active' => 1]);
        $user->givePermissionTo(['org.prsn.vw', 'org.prsn.cr', 'org.prsn.ed']);

        $this->actingAs($user, 'backpack')->delete('/admin/org/person/999999999')->assertForbidden();
    }
}
