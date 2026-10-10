<?php

namespace App\Exceptions;

use App\Enums\ErrorCodeEnum;
use Exception;

/** API: the user may not perform the action (with the resource and permission concerned). */
class AuthorizationException extends ApplicationException
{
    /** An authorization exception for an action, optional resource and permission. */
    public function __construct(
        string $action = 'perform this action',
        ?string $resource = null,
        ?string $permission = null,
        ?Exception $previous = null
    ) {
        $message = "You are not authorized to {$action}";
        if ($permission) {
            $message = "You don't have permission to {$permission}";
        }
        if ($resource) {
            $message .= " on {$resource}";
        }
        $message .= '.';

        parent::__construct($message, ErrorCodeEnum::AUTH_FORBIDDEN, 403, $previous);
    }
}
