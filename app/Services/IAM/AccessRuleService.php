<?php

declare(strict_types=1);

namespace App\Services\IAM;

use App\Models\IAM\AccessRule;
use App\Services\Platform\Notify\BusinessNotifier;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Access-map rules (`xlr8_iam_access_rule`, DEC-179) — their only write path (DEC-177). A rule names an admin route and
 * the permissions that open it (any one of them): at least one, each an existing web permission, never "open to all".
 * Saving or resetting a rule clears the cached map (`AccessMap::forget()`).
 *
 *   app(AccessRuleService::class)->set('org.branch.index', ['org.brch.vw', 'sls.bkng.vw'], 'Branch list for booking staff');
 *   app(AccessRuleService::class)->reset('org.branch.index');   // the code's own check applies again
 *
 * @extends EntityService<AccessRule>
 */
final class AccessRuleService extends EntityService
{
    protected function model(): string
    {
        return AccessRule::class;
    }

    protected function naturalKey(): array
    {
        return ['route_name'];
    }

    /** Field definitions (DEC-050): the route (fixed once saved), its permissions (any one opens it), a note, active. */
    public function fields(): array
    {
        return [
            Field::text('route_name', 191)->label('Route')->required()->immutable()->unique(),
            Field::json('permissions')->label('Permissions')->required()->rules('min:1')
                ->each('string', Rule::exists(config('permission.table_names.permissions'), 'name')->where('guard_name', 'web')),
            Field::text('note', 500)->label('Note'),
            Field::flag('is_active', true),
        ];
    }

    /**
     * Create or replace the active rule of a route.
     *
     * @param  list<string>  $permissions
     */
    public function set(string $routeName, array $permissions, ?string $note = null): AccessRule
    {
        $input = ['route_name' => $routeName, 'permissions' => array_values(array_unique(array_filter(array_map('trim', $permissions)))), 'note' => $note, 'is_active' => true];
        $existing = AccessRule::withTrashed()->where('route_name', $routeName)->first();
        if ($existing?->trashed()) {
            $existing->restore();
        }

        return $existing ? $this->update($existing, $input) : $this->create($input);
    }

    /** Deactivate a route's rule: the code's own check applies again (the row and its history stay). */
    public function reset(string $routeName): void
    {
        $rule = AccessRule::query()->where('route_name', $routeName)->first();
        if ($rule !== null && $rule->is_active) {
            $this->update($rule, ['is_active' => false]);
        }
    }

    /** @param  array<string, mixed>  $data */
    protected function beforeCreate(array &$data): void
    {
        if (! app(AccessMap::class)->isAdminRoute((string) ($data['route_name'] ?? ''))) {
            $this->fail('route_name', 'Not an admin route of this application.');
        }
    }

    /** @param  AccessRule  $model */
    protected function afterSave(Model $model, array $input, bool $created): void
    {
        app(AccessMap::class)->forget();
        app(BusinessNotifier::class)->system('access_rule', $model->route_name.' → '.($model->is_active ? implode(', ', (array) $model->permissions) : 'reset to the code check'));   // DEC-214 Y2
    }
}
