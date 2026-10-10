<?php

namespace App\Exceptions;

use App\Enums\ErrorCodeEnum;

/** API: the input failed validation (field errors). */
class ValidationException extends ApplicationException
{
    protected array $errors = [];

    /** A validation exception with a message, field errors and an optional error code. */
    public function __construct(
        string $message = 'Validation failed',
        array $errors = [],
        ?ErrorCodeEnum $errorCode = null
    ) {
        $this->errors = $errors;
        $errorCode = $errorCode ?? ErrorCodeEnum::VALIDATION_FAILED;
        parent::__construct($message, $errorCode, 422);
    }

    /** The field errors. */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
