<?php

namespace App\Services\IAM;

use App\Models\IAM\Module;
use App\Models\IAM\Permission;
use App\Models\IAM\Process;
use App\Support\Permissions\PermissionCode;

/** Read helpers for the module → process → permission catalogue (active modules, processes and permissions). */
class RbacService
{
    /**
     * Get all currently active Modules.
     */
    public function getActiveModules()
    {
        return Module::where('is_active', 1)->orderBy('name')->get();
    }

    /**
     * Get all currently active Processes for a specific Module.
     */
    public function getActiveProcessesByModule(string $moduleCode)
    {
        return Process::where('module_code', $moduleCode)
            ->where('is_active', 1)
            ->orderBy('name')
            ->get(['code', 'name']);
    }

    /**
     * Get names of active Processes by Module Code (UI Helper).
     */
    public function getActiveProcessNamesByModule(string $moduleCode): array
    {
        return Process::where('module_code', $moduleCode)
            ->where('is_active', 1)
            ->pluck('name')
            ->toArray();
    }

    /**
     * Get names of all Permissions linked to a Process Code (UI Helper).
     */
    public function getPermissionNamesByProcess(string $processCode): array
    {
        return Permission::where('process_code', $processCode)
            ->pluck('name')
            ->toArray();
    }

    /**
     * Extract the unique suffix from a permission name.
     */
    public function extractPermissionSuffix(string $permissionName): string
    {
        // DEC-104: sls.bkng.cr → CREATE (the form shows the activity in words)
        return PermissionCode::parse($permissionName)['activity'] ?? '';
    }
}
