<?php

namespace App\Models\IAM;

use App\Models\BaseModel;
use App\Models\Traits\HasColumnTransformations;
use Backpack\CRUD\app\Models\Traits\CrudTrait;

/**
 * An IAM module (`SLS`, `ORG` …): the first segment of every permission name (DEC-104).
 *
 * @property string $code
 * @property string $name
 * @property string|null $description hover text on the RBAC screens
 * @property bool $is_active
 */
class Module extends BaseModel
{
    use CrudTrait;
    use HasColumnTransformations;

    protected $table = 'xlr8_iam_module';

    protected $fillable = [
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

        'code' => [
            'trim',
            'uppercase_alphanumeric_dash_underscore',
        ],

        'name' => [
            'strip_tags',
            'trim_spaces',
            'title_case',
        ],

        'description' => [
            'strip_tags',
            'trim_spaces',
        ],
    ];

    /** The module's processes (by `module_code`). */
    public function processes()
    {
        return $this->hasMany(
            Process::class,
            'module_code',
            'code'
        );
    }

    /** The module's permissions, through its processes. */
    public function permissions()
    {
        return $this->hasManyThrough(
            Permission::class,
            Process::class,
            'module_code',
            'process_code',
            'code',
            'code'
        );
    }
}
