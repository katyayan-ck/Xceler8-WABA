<?php

declare(strict_types=1);

namespace App\Services\IAM;

use App\Models\Admin\UserType;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;

/**
 * Login user types (`xlr8_iam_user_type`: EMP, DSA, CUST …) — their only write path (DEC-177, to-do 1.61). Today only
 * `UserTypeSeeder` adds them; the code never changes once saved.
 *
 *   app(UserTypeService::class)->firstOrCreate(['code' => 'DSA'], ['display_name' => 'Direct Selling Agent']);
 *
 * @extends EntityService<UserType>
 */
final class UserTypeService extends EntityService
{
    protected function model(): string
    {
        return UserType::class;
    }

    /** Field definitions of a user type (the live columns). */
    public function fields(): array
    {
        return [
            Field::code('code', 50)->label('Code')->required()->unique()->immutable(),
            Field::text('display_name', 255)->label('Name')->required(),
            Field::make('description')->label('Description')->transform('trim')->rules('string'),
            Field::flag('is_active', true)->label('Active'),
        ];
    }
}
