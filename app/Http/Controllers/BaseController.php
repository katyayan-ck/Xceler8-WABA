<?php

namespace App\Http\Controllers;

use App\Enums\ErrorCodeEnum;
use App\Exceptions\ApiExceptionRenderer;
use App\Exceptions\ApplicationException;
use App\Exceptions\AuthorizationException;
use App\Support\ResponseCodes\ApiResponse;
use Exception;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Base for every API controller. All responses use the project response format (DEC-097 / DEC-098,
 * `App\Support\ResponseCodes\ApiResponse`): `successResponse()`, `paginatedResponse()`, `errorResponse()` and the
 * 401 / 403 / 404 helpers, and `handleException()` (the same mapping as uncaught exceptions,
 * `App\Exceptions\ApiExceptionRenderer`). The project code comes from the route's `response` default in `routes/api.php`.
 */
abstract class BaseController extends Controller
{
    use AuthorizesRequests;

    /**
     * Success in the project response format (DEC-097 / DEC-098): result `created` for 201, else `success`; the code comes
     * from the route's `response` default. A message the caller passes replaces the registry wording.
     *
     * @param  array<string, mixed>  $meta
     * @param  list<array{code?: string, message: string}>  $warnings
     */
    protected function successResponse(
        mixed $data = null,
        ?string $message = null,
        int $statusCode = 200,
        array $meta = [],
        array $warnings = []
    ): JsonResponse {
        $payload = $data === null || is_array($data) || is_object($data) ? $data : ['value' => $data];

        // the format's rule (DEC-098, to-do 1.3): `data` is an object; a list goes in `data.items` — collections and
        // resource collections always, plain arrays when they are a non-empty list (an empty [] stays `{}`)
        if ($payload instanceof ResourceCollection) {
            $payload = ['items' => $payload];
        } elseif ($payload instanceof Collection) {
            $payload = array_is_list($payload->all()) ? ['items' => $payload->values()] : $payload;
        } elseif (is_array($payload) && $payload !== [] && array_is_list($payload)) {
            $payload = ['items' => $payload];
        }

        return ApiResponse::make(request(), $statusCode === 201 ? 'created' : 'success', $payload, $message, [], $warnings, $meta);
    }

    /**
     * A page of a list: `data.items` + `meta.pagination` (page, per_page, total, last_page).
     */
    protected function paginatedResponse(
        mixed $data,
        object $paginator,
        ?string $message = null,
        int $statusCode = 200
    ): JsonResponse {
        return $this->successResponse(['items' => $data], $message, $statusCode, ApiResponse::pagination($paginator));
    }

    /**
     * An error in the project response format: the result digit follows the HTTP status; `errors` gets `{code, message}`
     * plus one entry per field error.
     *
     * @param  string  $code  ErrorCodeEnum value (or another stable code name)
     * @param  array<string, list<string>|string>  $errors  field errors
     */
    protected function errorResponse(
        string $message,
        string $code,
        int $status,
        array $errors = [],
        mixed $data = null
    ): JsonResponse {
        $result = match (true) {
            $status === 401 => 'unauthenticated',
            $status === 403 => 'forbidden',
            $status === 404 => 'not_found',
            $status === 422 => 'validation',
            $status === 504, $status === 408 => 'timeout',
            $status >= 500 => 'server_error',
            default => 'business_rule',
        };
        $issues = array_merge([ApiResponse::issue($message, $code)], ApiResponse::fieldErrors($errors));
        $payload = $data === null || is_array($data) || is_object($data) ? $data : ['value' => $data];

        return ApiResponse::make(request(), $result, $payload, $message, $issues);
    }

    /** 404 for a missing record. */
    protected function notFoundResponse(string $resource, $id = null): JsonResponse
    {
        $message = "{$resource} not found".($id !== null ? " with ID {$id}" : '');

        return $this->errorResponse($message, ErrorCodeEnum::RESOURCE_NOT_FOUND->value, 404);
    }

    /** 403 for an action the user may not take. */
    protected function forbiddenResponse(string $action, string $resource): JsonResponse
    {
        return $this->errorResponse("You are not authorized to {$action} {$resource}", ErrorCodeEnum::AUTH_FORBIDDEN->value, 403);
    }

    /** 401 when no user is signed in. */
    protected function unauthorizedResponse(string $message = 'Unauthorized'): JsonResponse
    {
        return $this->errorResponse($message, ErrorCodeEnum::AUTH_UNAUTHORIZED->value, 401);
    }

    /**
     * Handle exceptions uniformly with mapping to custom codes
     *
     * @param  Throwable  $e  Exception to handle
     * @param  string  $operation  Operation context for logging
     * @param  array  $context  Additional log context
     * @return JsonResponse Uniform error response
     */
    protected function handleException(
        Throwable $e,
        string $operation,
        array $context = []
    ): JsonResponse {

        $this->logException($e, $operation, $context);

        // the same mapping as uncaught API exceptions (DEC-097 / DEC-098)
        return ApiExceptionRenderer::toResponse($e, request());
    }

    /**
     * Log exception with context
     */
    private function logException(Throwable $e, string $context, array $data = []): void
    {
        $logContext = [
            'operation' => $context,
            'user_id' => auth()->id(),
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'exception_type' => get_class($e),
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString(),
        ];

        if (! empty($data)) {
            $logContext['additional_data'] = $data;
        }

        if ($e instanceof ApplicationException) {
            Log::warning("Application Exception: {$context}", $logContext);
        } else {
            Log::error("Exception Occurred: {$context}", $logContext);
        }
    }

    /**
     * Log audit trail for operations
     *
     * @param  string  $action  Action performed (create, update, delete, etc.)
     * @param  string  $resource  Resource type
     * @param  array  $changes  Changes made
     * @param  int|string|null  $resourceId  Resource identifier
     * @param  string|null  $status  Operation status
     */
    protected function logAudit(
        string $action,
        string $resource,
        array $changes = [],
        int|string|null $resourceId = null,
        ?string $status = 'success'
    ): void {
        $auditData = [
            'action' => $action,
            'resource' => $resource,
            'resource_id' => $resourceId,
            'status' => $status,
            'changes' => $changes,
            'user_id' => auth()->id(),
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'timestamp' => now()->toIso8601String(),
        ];

        Log::info("Audit: {$action} {$resource}", $auditData);
    }

    /**
     * Check authorization and throw exception if not allowed
     *
     * @throws AuthorizationException
     */
    public function authorize(string $ability, mixed $resource = null): void
    {
        if (! $this->canPerform($ability, $resource)) {
            // BUG-209: the arguments were swapped (a TypeError → 500); this is the 403 it always meant
            throw new AuthorizationException($ability);
        }
    }

    /**
     * Check if user can perform action (non-throwing version)
     */
    protected function canPerform(string $ability, mixed $resource = null): bool
    {
        // BUG-209: `parent::authorize()` does not exist on the base controller; ask the Gate (permissions are Gate
        // abilities through Spatie, and the superadmin bypass is a Gate `before` hook)
        return (bool) request()->user()?->can($ability, $resource ?? []);
    }
}
