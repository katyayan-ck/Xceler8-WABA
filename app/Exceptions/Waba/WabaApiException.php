<?php

declare(strict_types=1);

namespace App\Exceptions\Waba;

use RuntimeException;

/** An error answer from the WhatsApp Cloud (Graph) API, with Meta's error code and the readable message. */
final class WabaApiException extends RuntimeException
{
    /** Meta error codes meaning "slow down" (throughput / spam rate limit). */
    private const RATE_LIMIT = [4, 80007, 130429, 131056];

    /** Meta error codes meaning the API key is invalid or expired. */
    private const AUTH = [190, 102, 10, 200];

    /** Keep the message, metaCode, httpStatus, payload, uncertain, notSent for the run. */
    public function __construct(
        string $message,
        public readonly ?int $metaCode = null,
        public readonly int $httpStatus = 0,
        public readonly array $payload = [],
        public readonly bool $uncertain = false,   // the request may have reached WhatsApp (timeout): do not re-send blindly
        public readonly bool $notSent = false,     // no connection was made: safe to send again
    ) {
        parent::__construct($message, $metaCode ?? 0);
    }

    /** Build from a Graph API error body: {"error": {"message", "code", "error_user_msg", "error_data": {"details"}}}. */
    public static function fromResponse(int $status, array $body): self
    {
        $error = (array) ($body['error'] ?? []);
        $message = (string) ($error['error_user_msg'] ?? $error['error_data']['details'] ?? $error['message'] ?? 'WhatsApp API error (HTTP '.$status.')');
        if (! empty($error['error_user_title']) && ! empty($error['error_user_msg'])) {
            $message = $error['error_user_title'].': '.$error['error_user_msg'];
        }

        return new self($message, isset($error['code']) ? (int) $error['code'] : null, $status, $body);
    }

    /** The provider throttled the call (a rate-limit error code or HTTP 429): retry later. */
    public function isRateLimit(): bool
    {
        return in_array($this->metaCode, self::RATE_LIMIT, true) || $this->httpStatus === 429;
    }

    /** The API key or token was refused (an auth error code or HTTP 401): fix the account. */
    public function isAuthError(): bool
    {
        return in_array($this->metaCode, self::AUTH, true) || $this->httpStatus === 401;
    }
}
