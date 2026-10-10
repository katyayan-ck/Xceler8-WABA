<?php

namespace App\Exceptions;

use App\Enums\ErrorCodeEnum;
use Exception;
use Illuminate\Http\JsonResponse;
use Throwable;

/** Base of the API's typed exceptions: an ErrorCodeEnum, an HTTP status and field errors. */
abstract class ApplicationException extends Exception
{
    protected ErrorCodeEnum $errorCode;

    protected int $statusCode;

    protected array $errors = [];

    /** An application exception with a message, error code, HTTP status (from the code when null) and errors. */
    public function __construct(
        string $message,
        ErrorCodeEnum $errorCode = ErrorCodeEnum::SYSTEM_ERROR,
        ?int $statusCode = null,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
        $this->errorCode = $errorCode;
        $this->statusCode = $statusCode ?? $errorCode->statusCode();
    }

    /** The error code. */
    public function getErrorCode(): ErrorCodeEnum
    {
        return $this->errorCode;
    }

    /** The HTTP status. */
    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /** The field errors. */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /** Replace the field errors. */
    public function setErrors(array $errors): self
    {
        $this->errors = $errors;

        return $this;
    }

    /** The exception as a legacy JSON answer (status, code, message, errors). */
    public function toJsonResponse(): JsonResponse
    {
        $response = [
            'http_status' => $this->statusCode,
            'success' => false,
            'code' => $this->errorCode->value,
            'message' => $this->message,
            'timestamp' => now()->toIso8601String(),
        ];

        if (! empty($this->errors)) {
            $response['errors'] = $this->errors;
        }

        return response()->json($response, $this->statusCode);
    }
}
