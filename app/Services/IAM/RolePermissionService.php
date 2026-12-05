<?php

namespace App\Services\IAM;

use Spatie\Permission\Contracts\Role as RoleContract;

/**
 * Thin wrapper around Spatie's role<->permission assignment (Role has
 * permissions) so controllers/blades never call ->syncPermissions()/
 * ->permissions() directly — keeps the assignment logic in one place (SSOT).
 */
class RolePermissionService
{
    /**
     * Replace the role's permissions; an action brings its screen's view (DEC-174, `PermissionDependencyService`).
     *
     * @param  array<int, string>  $permissionCodes
     */
    public function syncRolePermissions(RoleContract $role, array $permissionCodes): void
    {
        $role->syncPermissions(app(PermissionDependencyService::class)->withViews(array_values($permissionCodes)));
    }

    /**
     * Replace the role's permissions with exactly these codes — no view added for an action. Only the owner's
     * designation mapping uses it (DEC-218 strict reset, `DesignationPermissionMapService`).
     *
     * @param  array<int, string>  $permissionCodes
     */
    public function syncExact(RoleContract $role, array $permissionCodes): void
    {
        $role->syncPermissions(array_values($permissionCodes));
    }

    /** @return array<int, string> */
    public function currentPermissionCodes(RoleContract $role): array
    {
        return $role->permissions()->pluck('name')->all();
    }
}
