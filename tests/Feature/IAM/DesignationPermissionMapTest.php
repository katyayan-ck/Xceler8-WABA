<?php

namespace Tests\Feature\IAM;

use App\Models\IAM\Permission;
use App\Models\IAM\Role;
use App\Models\IAM\UserPermissionDenial;
use App\Models\User;
use App\Services\IAM\DesignationPermissionMapService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * DEC-218 (owner 24-10, strict reset to `permission-roles.xlsx`): every designation holds exactly its rights in
 * `config/designation_permissions.php`, an unlisted one none, the superadmin is untouched. DEC-335: a person listed in
 * `config/user_permissions.php` holds exactly their listed codes (patterns resolved); everyone else's per-user grants
 * and denials are removed; an unknown code or pattern stops the apply.
 */
class DesignationPermissionMapTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_mapping_names_only_existing_designations_and_permissions(): void
    {
        $map = app(DesignationPermissionMapService::class);

        $this->assertNotEmpty($map->mapping());
        $this->assertArrayNotHasKey('SUPERADMIN', array_change_key_case($map->mapping(), CASE_UPPER));
        $this->assertSame([], $map->unknown());
    }

    public function test_apply_resets_every_designation_to_the_mapping_and_removes_user_overrides(): void
    {
        $mapping = app(DesignationPermissionMapService::class)->mapping();
        $listed = Role::query()->where('code', array_key_first($mapping))->firstOrFail();
        $unlisted = Role::query()->where('guard_name', 'web')->where('name', '!=', 'superadmin')
            ->whereNotIn('code', array_keys($mapping))->firstOrFail();
        $superadmin = Role::query()->where('name', 'superadmin')->firstOrFail();
        $listed->givePermissionTo('org.brch.vw');
        $unlisted->givePermissionTo('org.brch.vw');
        $superadminBefore = $superadmin->permissions()->pluck('name')->sort()->values()->all();
        $user = User::create(['username' => 'map_'.uniqid(), 'password' => bcrypt('password'), 'user_type' => 'Emp', 'is_active' => 1]);
        $user->givePermissionTo('org.locn.vw');
        UserPermissionDenial::query()->create(['user_id' => $user->id, 'permission_id' => Permission::query()->where('name', $mapping[$listed->code][0])->value('id')]);

        $dry = app(DesignationPermissionMapService::class)->apply(dryRun: true);
        $this->assertTrue($listed->fresh()->hasPermissionTo('org.brch.vw'), 'a dry run writes nothing');
        $this->assertGreaterThanOrEqual(1, $dry['direct_grants']);

        app(DesignationPermissionMapService::class)->apply();

        $this->assertEqualsCanonicalizing($mapping[$listed->code], $listed->fresh()->permissions()->pluck('name')->all());
        $this->assertSame([], $unlisted->fresh()->permissions()->pluck('name')->all());
        $this->assertSame($superadminBefore, $superadmin->fresh()->permissions()->pluck('name')->sort()->values()->all());
        $this->assertSame([], $user->fresh()->getDirectPermissions()->pluck('name')->all());
        $this->assertFalse(UserPermissionDenial::query()->where('user_id', $user->id)->exists());
    }

    /** DEC-335: the per-user file — exact grants for listed people, none for the others. */
    public function test_a_listed_person_holds_exactly_the_per_user_file_codes(): void
    {
        $listed = User::create(['username' => 'map_'.uniqid(), 'password' => bcrypt('password'), 'user_type' => 'Emp', 'is_active' => 1]);
        $listed->forceFill(['emp_code' => 'ZQ-'.random_int(10000, 99999)])->save();
        $other = User::create(['username' => 'map_'.uniqid(), 'password' => bcrypt('password'), 'user_type' => 'Emp', 'is_active' => 1]);
        $listed->givePermissionTo('org.locn.vw');   // not in the file: goes
        $other->givePermissionTo('org.locn.vw');    // not listed at all: goes
        $denied = Permission::query()->where('name', 'org.brch.vw')->firstOrFail();
        UserPermissionDenial::query()->create(['user_id' => $listed->id, 'permission_id' => $denied->id]);
        config(['user_permissions' => [$listed->emp_code => ['org.brch.*', 'waba.winb.mg'], 'ZQ-NOLOGIN' => ['waba.winb.mg']]]);
        $map = app(DesignationPermissionMapService::class);
        $expected = array_merge(Permission::query()->where('guard_name', 'web')->where('name', 'like', 'org.brch.%')->pluck('name')->all(), ['waba.winb.mg']);

        $dry = $map->apply(dryRun: true);
        $this->assertSame(['ZQ-NOLOGIN'], $dry['users_missing']);
        $this->assertSame(1, $dry['users_listed']);

        $map->apply();
        $this->assertEqualsCanonicalizing($expected, $listed->fresh()->getDirectPermissions()->pluck('name')->all());
        $this->assertFalse(UserPermissionDenial::query()->where('user_id', $listed->id)->exists());
        $this->assertSame([], $other->fresh()->getDirectPermissions()->pluck('name')->all());
    }

    /** DEC-335: a code or pattern that matches no permission stops the apply. */
    public function test_an_unknown_per_user_code_stops_the_apply(): void
    {
        config(['user_permissions' => ['BMPL-0772' => ['zz.none.*', 'waba.winb.mg']]]);
        $report = app(DesignationPermissionMapService::class)->apply();

        $this->assertSame(['BMPL-0772: zz.none.*'], $report['unknown']);
    }
}
