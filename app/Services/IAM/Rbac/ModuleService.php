<?php

declare(strict_types=1);

namespace App\Services\IAM\Rbac;

use App\Models\IAM\Module;
use App\Models\IAM\Process;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;
use Illuminate\Database\Eloquent\Model;

/**
 * IAM modules (`xlr8_iam_module`) — their only write path (DEC-050 / DEC-177, to-do 1.61). Fields: the former
 * `ModulesRequest` rules and the model's transforms. The code never changes once saved (module codes are permanent,
 * the project admin panel rules); a module with active processes cannot be deactivated (formerly `RbacService`).
 *
 * @extends EntityService<Module>
 */
final class ModuleService extends EntityService
{
    protected function model(): string
    {
        return Module::class;
    }

    /** Field definitions of a module (DEC-050). */
    public function fields(): array
    {
        return [
            Field::code('code', 50)->family('module')->label(__('iam.fields.code'))->required()->unique()->immutable(),
            Field::name('name')->label(__('iam.fields.name'))->required(),
            Field::make('description')->label(__('iam.fields.description'))->transform('strip_tags', 'trim_spaces')->rules('string'),
            Field::flag('is_active')->label(__('iam.fields.is_active')),
        ];
    }

    /**
     * @param  Module  $model
     * @param  array<string, mixed>  $data
     */
    protected function beforeUpdate(Model $model, array &$data): void
    {
        if ($model->is_active && array_key_exists('is_active', $data) && ! $data['is_active']) {
            $active = Process::query()->where('module_code', $model->code)->where('is_active', 1)->count();
            if ($active > 0) {
                $this->fail('is_active', "Cannot deactivate the module: {$active} active process(es) exist.");
            }
        }
    }
}
