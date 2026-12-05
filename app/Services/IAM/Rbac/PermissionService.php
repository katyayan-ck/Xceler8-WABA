<?php

declare(strict_types=1);

namespace App\Services\IAM\Rbac;

use App\Models\IAM\Permission;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;
use App\Support\Permissions\PermissionCode;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\PermissionRegistrar;

/**
 * IAM permissions (`xlr8_iam_permissions`, Spatie) — their only write path (DEC-050 / DEC-177, to-do 1.61). Fields: the
 * former `PermissionRequest` rules and the model's transforms: module / process references, the name in the DEC-104
 * form `{module}.{process}.{activity}` (unique, never changed once saved — code checks it), the guard (`web`), the
 * description (hover text, 500). The model still fills a missing description (DEC-104); every save clears Spatie's
 * permission cache.
 *
 *   app(PermissionService::class)->create(['module_code' => 'SLS', 'process_code' => 'BKNG', 'name' => 'sls.bkng.kyc']);
 *
 * @extends EntityService<Permission>
 */
final class PermissionService extends EntityService
{
    protected function model(): string
    {
        return Permission::class;
    }

    protected function naturalKey(): array
    {
        return ['name'];
    }

    /** Field definitions of a permission (DEC-050). */
    public function fields(): array
    {
        return [
            Field::reference('module_code', 'xlr8_iam_module', 50)->label(__('iam.fields.module_code'))->required(),
            Field::make('process_code')->label(__('iam.fields.process_code'))->format('Process code')
                ->transform('trim', 'uppercase_alphanumeric_dash_underscore')->rules('string', 'max:50', 'exists:xlr8_iam_process,code')->required(),
            Field::make('name')->label(__('iam.fields.name'))->format('{module}.{process}.{activity}, lower-case (DEC-104)')
                ->transform('trim')->rules('string', 'regex:'.PermissionCode::PATTERN)->required()->unique()->immutable(),
            Field::make('guard_name')->label(__('iam.fields.guard_name'))->transform('trim')->rules('string', 'in:web')->default('web'),
            Field::text('description', 500)->label(__('iam.fields.description')),
        ];
    }

    /** @param  Permission  $model */
    protected function afterSave(Model $model, array $input, bool $created): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
