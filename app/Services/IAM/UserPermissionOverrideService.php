<?php

namespace App\Services\IAM;

use App\Models\IAM\Permission;
use App\Models\IAM\UserPermissionDenial;
use App\Models\User;
use App\Services\Platform\Notify\BusinessNotifier;
use Spatie\Permission\Contracts\Role as RoleContract;
use Spatie\Permission\PermissionRegistrar;

/**
 * A user's own permission overrides on top of their designation (role): the direct grants (Spatie
 * `model_has_permissions`) and the explicit denials (`xlr8_iam_user_permission_denials`). The only writer of the
 * denials (DEC-177) — the user create / edit and revoke-access screens call it.
 */
class UserPermissionOverrideService
{
    /**
     * Make the user's overrides exactly these: `$added` granted directly, `$removed` denied even when the role grants
     * them. An action the user ends up with brings its screen's view (DEC-174, `PermissionDependencyService`); unknown
     * permission names are ignored.
     *
     * @param  array<int, string>  $added
     * @param  array<int, string>  $removed
     * @return array{added: array<int, string>, removed: array<int, string>} the overrides as saved
     */
    public function apply(User $user, array $added, array $removed, ?RoleContract $role): array
    {
        ['added' => $added, 'removed' => $removed] = app(PermissionDependencyService::class)
            ->normaliseOverrides($role?->permissions()->pluck('name')->all() ?? [], array_values($added), array_values($removed));
        $before = [$user->getDirectPermissions()->pluck('name')->sort()->values()->all(),
            Permission::query()->whereIn('id', UserPermissionDenial::query()->where('user_id', $user->id)->pluck('permission_id'))->pluck('name')->sort()->values()->all()];
        $user->syncPermissions($added);

        UserPermissionDenial::query()->where('user_id', $user->id)->delete();
        foreach (Permission::query()->whereIn('name', $removed)->pluck('id') as $permissionId) {
            UserPermissionDenial::query()->create([
                'user_id' => $user->id,
                'permission_id' => $permissionId,
                'created_by' => auth()->id(),
            ]);
        }

        $after = [collect($added)->sort()->values()->all(), collect($removed)->sort()->values()->all()];
        if ($after !== $before) {
            app(BusinessNotifier::class)->accessChanged($user, 'personal permissions');   // DEC-214 H3
        }

        return ['added' => $added, 'removed' => $removed];
    }

    /** Remove the user's own overrides (direct grants and denials), keeping the designation — DEC-218 strict reset. */
    public function clearOverrides(User $user): void
    {
        $user->syncPermissions([]);
        UserPermissionDenial::query()->where('user_id', $user->id)->delete();
    }

    /**
     * DEC-335: make the user's direct grants exactly these permission codes (from `config/user_permissions.php`) and clear
     * their denials — the per-user side of `iam:apply-designation-permissions`.
     *
     * @param  list<string>  $codes
     */
    public function syncDirect(User $user, array $codes): void
    {
        $user->syncPermissions($codes);
        UserPermissionDenial::query()->where('user_id', $user->id)->delete();
    }

    /** Take every access away (revoke access): no role, no direct grant, no denial left; the permission cache is cleared. */
    public function revokeAll(User $user): void
    {
        $user->syncRoles([]);
        $user->syncPermissions([]);
        UserPermissionDenial::query()->where('user_id', $user->id)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
