<?php

namespace App\Exceptions;

use App\Enums\ErrorCodeEnum;

/** API: too many requests for a resource within the window. */
class RateLimitException extends ApplicationException
{
    private int $retryAfterSeconds;

    private string $resource;

    /** A rate-limit exception for a resource, limit and window (seconds). */
    public function __construct(
        string $resource = 'Request',
        int $limit = 3,
        int $windowSeconds = 900
    ) {
        $this->resource = $resource;
        $this->retryAfterSeconds = $windowSeconds;
        $windowMinutes = ceil($windowSeconds / 60);
        $message = "Too many {$resource}. Maximum {$limit} allowed per {$windowMinutes} minutes.";
        parent::__construct($message, ErrorCodeEnum::AUTH_OTP_RATE_LIMIT, 429);
    }

    /** Seconds until another try is allowed. */
    public function getRetryAfterSeconds(): int
    {
        return $this->retryAfterSeconds;
    }

    /** What was rate-limited (e.g. OTP request). */
    public function getResource(): string
    {
        return $this->resource;
    }
}
