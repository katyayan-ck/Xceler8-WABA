<?php

declare(strict_types=1);

namespace App\Models\IAM;

use App\Models\BaseModel;
use App\Services\IAM\AccessRuleService;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * One access-map rule (DEC-179): the permissions that open an admin route (any one of them), overriding the route's
 * code check at runtime. Written only through `AccessRuleService` (DEC-177); every change is audited (DEC-108).
 *
 * @property int $id
 * @property string $route_name
 * @property list<string> $permissions
 * @property string|null $note
 * @property bool $is_active
 */
class AccessRule extends BaseModel implements Auditable
{
    use AuditableTrait;   // DEC-108: changes show in System → Audit log
    use SoftDeletes;

    protected $table = 'xlr8_iam_access_rule';

    protected $fillable = ['route_name', 'permissions', 'note', 'is_active'];

    protected string $entityService = AccessRuleService::class;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return array_merge(parent::casts(), ['permissions' => 'array', 'is_active' => 'boolean']);
    }
}
