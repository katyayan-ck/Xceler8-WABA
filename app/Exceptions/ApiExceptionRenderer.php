<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\ErrorCodeEnum;
use App\Support\ResponseCodes\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException as LaravelAuthorizationException;
use Illuminate\Auth\AuthenticationException as LaravelAuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException as LaravelValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Every exception on `api/*` answers in the project response format (DEC-097 / DEC-098) — registered in
 * `bootstrap/app.php` (`withExceptions()->render(...)`) and used by `BaseController::handleException()`, so a caught and
 * an uncaught exception answer alike. The result digit (and with it `project_response_code`, `http_response_code` and
 * `status`) follows the exception:
 *
 *   validation → 3 · not signed in → 0 · forbidden → 5 · not found → 4 · other 4xx / business rules → 6 ·
 *   outside-service timeout → 7 · outside-service failure → 8 · anything else → 9
 *
 * `errors` lists what went wrong: field errors as `{field, code: VALIDATION, message}`, business errors as
 * `{code: <ErrorCodeEnum>, message}` (e.g. `AUTH_USER_NOT_FOUND`), server errors as `{code: SYSTEM_ERROR, message}` with
 * the `request_id` to quote — never internals (with `APP_DEBUG=true` a `meta.debug` block is added for developers).
 * Rate-limit / Allow headers are kept.
 */
final class ApiExceptionRenderer
{
    /** The `withExceptions()->render()` callback: the format for `api/*`, null (Laravel's own rendering) otherwise. */
    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*') || $e instanceof HttpResponseException) {
            return null;
        }

        return self::toResponse($e, $request);
    }

    /**
     * Any exception as a project-format JSON answer (DEC-097 / DEC-098): classified to a result, errors and a message.
     */
    public static function toResponse(Throwable $e, ?Request $request = null): JsonResponse
    {
        $request ??= request();
        [$result, $errors, $message] = self::classify($e);
        $meta = [];
        if ($result === 'server_error' && config('app.debug')) {
            $meta['debug'] = ['exception' => $e::class, 'message' => $e->getMessage(), 'at' => $e->getFile().':'.$e->getLine()];
        }

        $response = ApiResponse::make($request, $result, null, $message, $errors, [], $meta);
        if ($e instanceof HttpExceptionInterface) {
            $response->headers->add(array_intersect_key($e->getHeaders(), array_flip(['Retry-After', 'X-RateLimit-Limit', 'X-RateLimit-Remaining', 'Allow'])));
        }

        return $response;
    }

    /**
     * @return array{0: string, 1: list<array<string, string>>, 2: ?string} result name, errors, message (null = the registry's)
     */
    private static function classify(Throwable $e): array
    {
        if ($e instanceof LaravelValidationException) {
            return ['validation', ApiResponse::fieldErrors($e->errors()), null];
        }
        if ($e instanceof ApplicationException) {
            $errors = [ApiResponse::issue($e->getMessage() ?: $e->getErrorCode()->message(), $e->getErrorCode()->value)];
            if ($e->getErrors() !== []) {
                $errors = array_merge($errors, ApiResponse::fieldErrors($e->getErrors()));
            }

            return [self::byStatus($e->getStatusCode()), $errors, $e->getMessage() ?: null];
        }
        if ($e instanceof LaravelAuthenticationException) {
            return ['unauthenticated', [ApiResponse::issue('Please sign in again.', ErrorCodeEnum::AUTH_UNAUTHORIZED->value)], null];
        }
        if ($e instanceof LaravelAuthorizationException) {
            return ['forbidden', [ApiResponse::issue('You are not authorized for this action.', ErrorCodeEnum::AUTH_FORBIDDEN->value)], null];
        }
        if ($e instanceof ModelNotFoundException || ($e instanceof HttpExceptionInterface && $e->getPrevious() instanceof ModelNotFoundException)) {
            return ['not_found', [ApiResponse::issue('Resource not found.', ErrorCodeEnum::RESOURCE_NOT_FOUND->value)], null];
        }
        if ($e instanceof ConnectionException) {
            return ['timeout', [ApiResponse::issue('An outside service did not answer in time.', 'EXTERNAL_TIMEOUT')], null];
        }
        if ($e instanceof RequestException) {
            return ['external_failed', [ApiResponse::issue('An outside service returned an error.', 'EXTERNAL_FAILED')], null];
        }
        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $result = self::byStatus($status);
            $own = $status < 500 && ! in_array($status, [404, 405], true) ? (string) $e->getMessage() : '';   // route-miss texts are internal

            return [$result, [ApiResponse::issue($own !== '' ? $own : self::statusText($status), self::statusCode($status))], $own !== '' ? $own : null];
        }

        return ['server_error', [ApiResponse::issue('An unexpected error occurred. Quote the request id to support.', ErrorCodeEnum::SYSTEM_ERROR->value)], null];
    }

    private static function byStatus(int $status): string
    {
        return match (true) {
            $status === 401 => 'unauthenticated',
            $status === 403 => 'forbidden',
            $status === 404 => 'not_found',
            $status === 422 => 'validation',
            $status === 504, $status === 408 => 'timeout',
            $status >= 500 => 'server_error',
            default => 'business_rule',
        };
    }

    private static function statusCode(int $status): string
    {
        return match ($status) {
            400 => ErrorCodeEnum::REQUEST_INVALID->value,
            401 => ErrorCodeEnum::AUTH_UNAUTHORIZED->value,
            403 => ErrorCodeEnum::AUTH_FORBIDDEN->value,
            404 => ErrorCodeEnum::RESOURCE_NOT_FOUND->value,
            405 => ErrorCodeEnum::REQUEST_METHOD_NOT_ALLOWED->value,
            409 => ErrorCodeEnum::RESOURCE_CONFLICT->value,
            422 => ErrorCodeEnum::VALIDATION_FAILED->value,
            423 => ErrorCodeEnum::RESOURCE_LOCKED->value,
            429 => ErrorCodeEnum::REQUEST_RATE_LIMITED->value,
            503 => ErrorCodeEnum::SERVICE_UNAVAILABLE->value,
            default => ErrorCodeEnum::SYSTEM_ERROR->value,
        };
    }

    private static function statusText(int $status): string
    {
        return match ($status) {
            404 => 'Resource not found.',
            405 => 'This method is not allowed here.',
            429 => 'Too many requests. Please wait and try again.',
            503 => 'The service is temporarily unavailable.',
            default => 'The request could not be completed.',
        };
    }
}
