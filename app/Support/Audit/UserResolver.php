<?php

namespace App\Support\Audit;

use App\Models\User;
use App\Services\IAM\ImpersonationService;
use OwenIt\Auditing\Resolvers\UserResolver as BaseResolver;

/**
 * Audit actor (config `audit.user.resolver`): the signed-in user, except while a superadmin uses "Login As"
 * (DEC-117) — then the real superadmin, so an audit never claims the impersonated user made a change.
 */
class UserResolver extends BaseResolver
{
    /** The real actor of the current request. */
    public static function resolve()
    {
        $realId = app(ImpersonationService::class)->realUserId();

        return $realId !== null ? User::query()->find($realId) : parent::resolve();
    }
}
