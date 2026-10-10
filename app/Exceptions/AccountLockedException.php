<?php

namespace App\Exceptions;

use App\Enums\ErrorCodeEnum;

/** API: the account is locked after repeated failed attempts (with the lock length). */
class AccountLockedException extends ApplicationException
{
    private int $lockDurationMinutes = 30;

    /** A lock exception with its message and lock length in minutes. */
    public function __construct(
        string $message = 'Account locked due to multiple failed attempts',
        int $lockDurationMinutes = 30
    ) {
        $this->lockDurationMinutes = $lockDurationMinutes;
        parent::__construct($message, ErrorCodeEnum::AUTH_FORBIDDEN, 403);
    }

    /** How long the lock lasts, in minutes. */
    public function getLockDurationMinutes(): int
    {
        return $this->lockDurationMinutes;
    }
}
