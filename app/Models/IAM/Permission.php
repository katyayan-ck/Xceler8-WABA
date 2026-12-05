<?php

namespace App\Models\IAM;

use App\Models\Traits\HasColumnTransformations;
use App\Services\IAM\Rbac\PermissionService;
use App\Support\Permissions\PermissionCode;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Permission as SpatiePermission;

/**
 * A permission `{module}.{process}.{activity}` (DEC-104) with its module / process codes and a plain-English
 * description (filled from PermissionCode::describe() when saved blank).
 *
 * @property string|null $module_code
 * @property string|null $process_code
 * @property string|null $description
 * @property mixed $created_by
 * @property mixed $updated_by
 */
class Permission extends SpatiePermission
{
    use CrudTrait, HasColumnTransformations, HasFactory;

    protected $fillable = [
        'name',
        'guard_name',
        'module_code',
        'process_code',
        'description',   // what the permission lets a user do; shown on hover (DEC-104)
    ];

    protected function casts(): array
    {
        return array_merge(parent::casts(), [
            // No additional casts needed for now
        ]);
    }

    /** DEC-050 / DEC-177: the field rules and transforms live in the entity service (the only write path). */
    protected string $entityService = PermissionService::class;

    // MANUAL AUDIT (Because it extends SpatiePermission, not BaseModel)

    protected static function resolveActorId(): ?int
    {
        if (app()->runningInConsole()) {
            return config('app.system_user_id');
        }

        return auth()->check() ? auth()->id() : null;
    }

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            $userId = self::resolveActorId();
            if ($userId && empty($model->created_by)) {
                $model->created_by = $userId;
            }
            if ($userId && empty($model->updated_by)) {
                $model->updated_by = $userId;
            }
        });

        // DEC-104: a permission saved without a description gets the default one (screen, import or seeder alike)
        static::saving(function (self $model): void {
            if (trim((string) $model->description) === '') {
                $model->description = PermissionCode::describe(
                    (string) $model->name,
                    (string) (Module::query()->where('code', $model->module_code)->value('name') ?? $model->module_code),
                    (string) (Process::query()->where('module_code', $model->module_code)->where('code', $model->process_code)->value('name') ?? $model->process_code),
                );
            }
        });

        static::updating(function (self $model): void {
            $userId = self::resolveActorId();
            if ($userId) {
                $model->updated_by = $userId;
            }
        });
    }

    // RELATIONS (Code-based)

    /**
     * The permission's module (by code).
     *
     * @return BelongsTo<Module, $this>
     */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_code', 'code');
    }

    /**
     * The permission's process (by code).
     *
     * @return BelongsTo<Process, $this>
     */
    public function process(): BelongsTo
    {
        return $this->belongsTo(Process::class, 'process_code', 'code');
    }
}
