<?php

declare(strict_types=1);

namespace App\Services\IAM\Rbac;

use App\Models\IAM\Permission;
use App\Models\IAM\Process;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;
use Illuminate\Database\Eloquent\Model;

/**
 * IAM processes (`xlr8_iam_process`) — their only write path (DEC-050 / DEC-177, to-do 1.61). Fields: the former
 * `ProcessRequest` rules and the model's transforms. The code never changes once saved (permanent, like module codes);
 * a process that still has permissions cannot be deactivated (formerly `RbacService`).
 *
 * @extends EntityService<Process>
 */
final class ProcessService extends EntityService
{
    protected function model(): string
    {
        return Process::class;
    }

    /** Field definitions of a process (DEC-050). */
    public function fields(): array
    {
        return [
            Field::reference('module_code', 'xlr8_iam_module', 50)->label(__('iam.fields.module_code'))->required(),
            Field::code('code', 50)->family('process')->label(__('iam.fields.code'))->required()->unique()->immutable(),
            Field::make('name')->label(__('iam.fields.name'))->format('Name: Title Case, max 255')
                ->transform('trim_spaces', 'title_case')->rules('string', 'max:255')->required(),
            Field::make('description')->label(__('iam.fields.description'))->transform('trim')->rules('string'),
            Field::flag('is_active')->label(__('iam.fields.is_active')),
        ];
    }

    /**
     * @param  Process  $model
     * @param  array<string, mixed>  $data
     */
    protected function beforeUpdate(Model $model, array &$data): void
    {
        if ($model->is_active && array_key_exists('is_active', $data) && ! $data['is_active']) {
            $count = Permission::query()->where('process_code', $model->code)->count();
            if ($count > 0) {
                $this->fail('is_active', "Cannot deactivate the process: {$count} permission(s) exist.");
            }
        }
    }
}
