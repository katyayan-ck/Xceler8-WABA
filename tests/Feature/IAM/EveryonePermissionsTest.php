<?php

namespace Tests\Feature\IAM;

use App\Models\User;
use App\Services\IAM\AccessMap;
use App\Services\Platform\Approval\ApprovalService;
use App\Services\Platform\Settings\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Platform\Concerns\PlatformFixtures;
use Tests\TestCase;

/**
 * DEC-226 (owner 30-10): every signed-in user holds the everyday rights of `config/everyone_permissions.php` — My Docs,
 * My tasks, My tickets and raising approvals — whatever their designation; approving stays with the users who hold a
 * level on the request, and the admin codes stay with their holders.
 */
class EveryonePermissionsTest extends TestCase
{
    use DatabaseTransactions;
    use PlatformFixtures;

    public function test_every_signed_in_user_holds_the_everyday_rights_and_opens_the_screens(): void
    {
        $user = User::query()->findOrFail($this->staffWithDesignations(1)->first()->id);
        $viaRole = $user->getPermissionsViaRoles()->pluck('name')->all();

        foreach (config('everyone_permissions') as $code) {
            $this->assertTrue($user->can($code), $code);
        }
        foreach (['utl.appr.ad', 'utl.appr.rp', 'utl.docs.mg', 'utl.docs.fldr', 'utl.tckt.desk', 'utl.task.ad'] as $code) {
            if (! in_array($code, $viaRole, true) && ! $user->hasDirectPermission($code)) {
                $this->assertFalse($user->can($code), $code.' stays with its holders');
            }
        }

        $this->actingAs($user, 'backpack');
        foreach (['utils.docs.index', 'utils.tasks.index', 'utils.tickets.index', 'utils.approvals.index', 'utils.approvals.create'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    /** DEC-226: an everyday code opens only its own screens — never another route through an access rule or OR door. */
    public function test_an_everyday_code_never_opens_another_screen_through_a_rule_or_door(): void
    {
        $user = User::query()->findOrFail($this->staffWithDesignations(1)->first()->id);
        $map = app(AccessMap::class);

        $this->assertTrue($map->holds($user, 'utl.appr.vw', 'utils.approvals.index'), 'its own screen');
        $this->assertFalse($map->holds($user, 'utl.appr.vw', 'sales.booking.insurance.update'), 'a rule naming it must not open booking insurance to everybody');
    }

    public function test_anyone_may_raise_an_approval_but_only_a_level_holder_approves(): void
    {
        $staff = $this->staffWithDesignations(4);
        [$requester, $approver, , $outsider] = $staff->pluck('id')->all();
        // levels for the 2nd and 3rd designations only; the 4th user holds no level
        $this->approvalRule('extra_disc', [[$staff[1]->designation_code, 5000], [$staff[2]->designation_code, 8000]], ['model' => 'NEXON']);
        app(SettingsService::class)->set('approval.auto_accept_own_power', false);
        $engine = app(ApprovalService::class);

        $this->assertTrue(User::query()->findOrFail($requester)->can('utl.appr.request'));
        $opened = $engine->open(['type' => 'QUOTE', 'id' => 8821], 'DISCOUNT.EXTRA', 'extra_disc', ['asked' => 4000, 'scope' => ['model' => 'NEXON']], $requester);
        $this->assertTrue($opened->ok, $opened->message);

        $this->assertSame('NO_AUTHORITY', $engine->counter((int) $opened->get('id'), $outsider, 4000)->code);
        $this->assertTrue($engine->counter((int) $opened->get('id'), $approver, 4000)->ok);
    }
}
