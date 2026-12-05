<?php

namespace Tests\Feature\IAM;

use App\Models\IAM\Permission;
use App\Models\IAM\Role;
use App\Models\IAM\UserPermissionDenial;
use App\Models\User;
use App\Services\IAM\UserPermissionOverrideService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * A user's own permission overrides (DEC-177: the denials have one writer): a direct grant on top of the designation,
 * a denial that beats the designation, saving again replaces both, and revoking access leaves nothing behind.
 */
class UserPermissionOverrideServiceTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array{0: User, 1: Role, 2: string, 3: string} user, role, a role permission, a permission outside the role */
    private function arrange(): array
    {
        // a designation holding a view with no action of the same screen (an action keeps its view, DEC-174), so the
        // denial of that view stands
        $role = null;
        $own = null;
        foreach (Role::query()->where('name', '!=', 'superadmin')->whereHas('permissions', null, '>=', 2)->get() as $candidate) {
            $names = $candidate->permissions()->pluck('name')->all();
            $own = collect($names)->first(fn (string $n) => str_ends_with($n, '.vw')
                && collect($names)->filter(fn (string $o) => $o !== $n && str_starts_with($o, substr($n, 0, -2)))->isEmpty());
            if ($own !== null) {
                $role = $candidate;
                break;
            }
        }
        $user = User::query()->where('is_active', true)->whereDoesntHave('roles', fn ($q) => $q->where('name', 'superadmin'))->first();
        if (! $role || ! $user) {
            $this->markTestSkipped('needs a designation with a stand-alone view permission and a non-superadmin user');
        }
        $user->syncRoles([$role]);
        $outside = Permission::query()->where('name', 'like', '%.vw')->whereNotIn('name', $role->permissions()->pluck('name'))->value('name');
        if (! $outside) {
            $this->markTestSkipped('needs a view permission outside the designation');
        }

        return [$user, $role, (string) $own, (string) $outside];
    }

    public function test_overrides_grant_deny_and_are_replaced_on_the_next_save(): void
    {
        [$user, $role, $own, $outside] = $this->arrange();
        $service = app(UserPermissionOverrideService::class);

        $saved = $service->apply($user, [$outside], [$own], $role);

        $this->assertContains($outside, $saved['added']);
        $this->assertTrue($user->fresh()->hasDirectPermission($outside));
        $ownId = Permission::query()->where('name', $own)->value('id');
        $this->assertTrue(UserPermissionDenial::query()->where('user_id', $user->id)->where('permission_id', $ownId)->exists());
        $this->assertFalse($user->fresh()->can($own), 'a denial beats the designation');

        $service->apply($user->fresh(), [], [], $role);

        $this->assertFalse(UserPermissionDenial::query()->where('user_id', $user->id)->exists());
        $this->assertFalse($user->fresh()->hasDirectPermission($outside));
    }

    public function test_revoke_all_leaves_no_role_grant_or_denial(): void
    {
        [$user, $role, $own, $outside] = $this->arrange();
        $service = app(UserPermissionOverrideService::class);
        $service->apply($user, [$outside], [$own], $role);

        $service->revokeAll($user);

        $user = $user->fresh();
        $this->assertCount(0, $user->roles);
        $this->assertCount(0, $user->getDirectPermissions());
        $this->assertFalse(UserPermissionDenial::query()->where('user_id', $user->id)->exists());
    }
}
