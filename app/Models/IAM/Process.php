<?php

namespace App\Models\IAM;

use App\Models\BaseModel;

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

    protected array $columnTransformations = [
        'code' => ['trim', 'uppercase_alphanumeric_dash_underscore'],
        'module_code' => ['trim', 'uppercase_alphanumeric_dash_underscore'],
        'name' => ['trim_spaces', 'title_case'],
    ];

    /** Routes bind processes by `code`. */
    public function getRouteKeyName(): string
    {
        return 'code';
    }

    // RELATIONS (Code-based)

    /** The process's module (by code). */
    public function module()
    {
        return $this->belongsTo(Module::class, 'module_code', 'code');
    }

    /** The process's permissions (by `process_code`). */
    public function permissions()
    {
        return $this->hasMany(Permission::class, 'process_code', 'code');
    }

    // SCOPES

    // public function scopeActive($query)
    // {
    //     return $query->where('is_active', true);
    // }
}
