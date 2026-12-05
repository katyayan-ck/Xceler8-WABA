<?php

declare(strict_types=1);

namespace App\Services\Platform\Docs;

use App\Models\Admin\UserScope;
use App\Models\User;
use App\Models\Utilities\Docs\DocShare;
use Illuminate\Database\Eloquent\Builder;

/**
 * The live My Docs shares that reach a user (DEC-225): direct USER shares and shares to the user's designation,
 * department or active org scopes, as the highest level per target. Read-only; used by `DocsService` (levels,
 * visibility) and `DocFolderService` (tree, lists). Shares are written only by `DocShareService`.
 */
final class DocGrants
{
    /**
     * Levels per target for the user.
     *
     * @return array{DOCUMENT: array<int, string>, FOLDER: array<int, string>, GROUP: array<int, string>}
     */
    public function for(User $user): array
    {
        $grants = ['DOCUMENT' => [], 'FOLDER' => [], 'GROUP' => []];
        $rows = $this->matching(DocShare::query()->live(), $user)->get(['target_type', 'target_id', 'level']);
        foreach ($rows as $row) {
            if (isset($grants[$row->target_type])) {
                $grants[$row->target_type][$row->target_id] = DocShare::max($grants[$row->target_type][$row->target_id] ?? null, $row->level);
            }
        }

        return $grants;
    }

    /**
     * Narrow a share query to the shares that reach the user (USER, DESIGNATION, DEPARTMENT, SCOPE).
     *
     * @param  Builder<DocShare>  $query
     * @return Builder<DocShare>
     */
    public function matching(Builder $query, User $user): Builder
    {
        $user->loadMissing('employee');
        $designation = strtoupper((string) $user->employee?->designation_code);
        $department = strtoupper((string) $user->employee?->primary_dept_code);
        $scopes = UserScope::query()->where('user_id', $user->id)->where('is_active', true)->get(['scope_type', 'scope_code']);

        return $query->where(function (Builder $q) use ($user, $designation, $department, $scopes) {
            $q->where(fn (Builder $w) => $w->where('grantee_type', 'USER')->where('user_id', $user->id));
            if ($designation !== '') {
                $q->orWhere(fn (Builder $w) => $w->where('grantee_type', 'DESIGNATION')->where('grantee_code', $designation));
            }
            if ($department !== '') {
                $q->orWhere(fn (Builder $w) => $w->where('grantee_type', 'DEPARTMENT')->where('grantee_code', $department));
            }
            foreach ($scopes as $scope) {
                $q->orWhere(fn (Builder $w) => $w->where('grantee_type', 'SCOPE')->where('scope_type', strtolower((string) $scope->scope_type))
                    ->where('grantee_code', strtoupper((string) $scope->scope_code)));
            }
        });
    }
}
