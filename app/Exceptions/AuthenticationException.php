<?php

namespace App\Exceptions;

use App\Enums\ErrorCodeEnum;

/** API: sign-in failed or the token is not accepted. */
class AuthenticationException extends ApplicationException
{
    /** An authentication exception from an error code (or a code string), optional message and status. */
    public function __construct(
        ErrorCodeEnum|string $errorCode = ErrorCodeEnum::AUTH_UNAUTHORIZED,
        ?string $message = null,
        ?int $statusCode = null
    ) {
        if (is_string($errorCode)) {
            $message = $errorCode;
            $errorCode = ErrorCodeEnum::AUTH_UNAUTHORIZED;
        }

        $message = $message ?? $errorCode->message();
        $statusCode = $statusCode ?? $errorCode->statusCode();

        parent::__construct($message, $errorCode, $statusCode);
    }
}
