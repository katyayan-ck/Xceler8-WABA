<?php

namespace App\Models\IAM;

use App\Models\BaseModel;
use App\Services\IAM\Rbac\ProcessService;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An IAM process inside a module (`SLS` / `BKNG` …): the second segment of every permission name (DEC-104).
 *
 * @property string $module_code
 * @property string $code
 * @property string $name
 * @property string|null $description hover text on the RBAC screens
 * @property bool $is_active
 */
class Process extends BaseModel
{
    protected $table = 'xlr8_iam_process';

    protected $fillable = [
        'module_code',
        'code',
        'name',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            'is_active' => 'boolean',
        ]);
    }

    /** DEC-050 / DEC-177: the field rules and transforms live in the entity service (the only write path). */
    protected string $entityService = ProcessService::class;

    /** Routes bind processes by `code`. */
    public function getRouteKeyName(): string
    {
        return 'code';
    }

    // RELATIONS (Code-based)

    /**
     * The process's module (by code).
     *
     * @return BelongsTo<Module, $this>
     */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_code', 'code');
    }

    /** The process's permissions (by `process_code`). */
    public function permissions()
    {
        return $this->hasMany(Permission::class, 'process_code', 'code');
    }

    // SCOPES

}
