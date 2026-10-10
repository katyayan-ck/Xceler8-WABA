<?php

namespace App\Support\ResponseCodes;

use App\Support\ErrorRef;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * The project API response format (DEC-097 / DEC-098) — every API answer, success or error:
 *
 *   { "api": "auth/request-otp", "method": "post", "api_version": "v1",
 *     "http_response_code": 200, "status": "Success",
 *     "project_response_code": 2002401, "project_response_key": "IAM.AUTH.OTP.SUCCESS",
 *     "project_response_message": "OTP sent to your registered mobile number.",
 *     "data": { … }, "errors": [], "warnings": [], "meta": { },
 *     "request_id": "K7Q2M9XA", "timestamp": "2026-10-03T14:05:00+05:30", "time_taken": 42, "sync_timestamp": null }
 *
 * - `api` = the route path without `api/v{n}/` (the called path for an unknown URL); `method` lower-case.
 * - The code comes from the route's `response` default (`MOD.PROC.ACT`, set in `routes/api.php`) plus the result
 *   (`ResponseCodeRegistry`); HTTP code and `status` (Success / Failed / Timeout) follow the result digit.
 * - `data` = results only, always an object. `errors` = `[{field?, code, message}]` (empty on success). `warnings` =
 *   non-blocking notes `[{code?, message}]`. `meta` = e.g. `{pagination: {page, per_page, total, last_page}}`.
 * - `request_id` = this request's reference (`ErrorRef`), also in every log entry of the request.
 * - `timestamp` = server time (IST, ISO-8601); `time_taken` = ms since the request started; `sync_timestamp` = null until
 *   its rule is agreed.
 *
 * Example: `return ApiResponse::make($request, 'success', ['user' => $dto]);`
 */
final class ApiResponse
{
    /** Used when a route declares no `response` (e.g. an unknown URL). */
    public const FALLBACK = 'SYS.SYS_GEN.VIEW';

    /**
     * @param  int|string  $result  result digit or name (`success`, `created`, `validation`, …)
     * @param  array<string, mixed>|object|null  $data
     * @param  list<array{field?: string, code?: string, message: string}>  $errors
     * @param  list<array{code?: string, message: string}>  $warnings
     * @param  array<string, mixed>  $meta
     * @param  array<string, string|int>  $replace  placeholders for the registry message
     */
    public static function make(Request $request, int|string $result, array|object|null $data = null, ?string $message = null,
        array $errors = [], array $warnings = [], array $meta = [], array $replace = []): JsonResponse
    {
        $registry = app(ResponseCodeRegistry::class);
        $code = self::code($request, $result);
        $parts = $registry->parse($code);

        return new JsonResponse([
            'api' => self::api($request),
            'method' => strtolower($request->method()),
            'api_version' => self::version($request),
            'http_response_code' => $registry->httpStatus($code),
            'status' => $registry->status($code),
            'project_response_code' => $code,
            'project_response_key' => strtoupper("{$parts['module']}.{$parts['process']}.{$parts['activity']}.{$parts['result']}"),
            'project_response_message' => $message ?? $registry->message($code, $replace),
            'data' => $data === null || $data === [] ? (object) [] : $data,
            'errors' => $errors,
            'warnings' => $warnings,
            'meta' => $meta === [] ? (object) [] : $meta,
            'request_id' => ErrorRef::get(),
            'timestamp' => now()->toIso8601String(),
            'time_taken' => self::elapsedMs($request),
            'sync_timestamp' => null,
        ], $registry->httpStatus($code));
    }

    /** One `errors` / `warnings` entry. */
    public static function issue(string $message, ?string $code = null, ?string $field = null): array
    {
        return array_filter(['field' => $field, 'code' => $code, 'message' => $message], fn ($v) => $v !== null);
    }

    /**
     * Field errors (`['mobile' => ['…', '…']]`) as `errors` entries.
     *
     * @param  array<string, list<string>|string>  $fieldErrors
     * @return list<array{field: string, code: string, message: string}>
     */
    public static function fieldErrors(array $fieldErrors, string $code = 'VALIDATION'): array
    {
        $out = [];
        foreach ($fieldErrors as $field => $messages) {
            foreach ((array) $messages as $message) {
                $out[] = ['field' => (string) $field, 'code' => $code, 'message' => (string) $message];
            }
        }

        return $out;
    }

    /** `meta.pagination` from a Laravel paginator. @return array<string, mixed> */
    public static function pagination(object $paginator): array
    {
        return ['pagination' => [
            'page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(),
            'total' => $paginator->total(), 'last_page' => $paginator->lastPage(),
        ]];
    }

    /** The MMPPAAR code for this request's route and a result. */
    public static function code(Request $request, int|string $result): int
    {
        $registry = app(ResponseCodeRegistry::class);
        [$module, $process, $activity] = explode('.', (string) ($request->route()?->defaults['response'] ?? self::FALLBACK)) + [null, null, null];
        try {
            return $registry->code((string) $module, (string) $process, (string) $activity, $result);
        } catch (InvalidArgumentException) {
            [$module, $process, $activity] = explode('.', self::FALLBACK);

            return $registry->code($module, $process, $activity, $result);
        }
    }

    private static function api(Request $request): string
    {
        $route = $request->route();
        $uri = $route !== null && isset($route->defaults['response']) ? $route->uri() : $request->path();   // unknown URL: the path called

        return (string) preg_replace('#^api/(v\d+/)?#', '', $uri);
    }

    private static function version(Request $request): ?string
    {
        return preg_match('#^api/(v\d+)(/|$)#', $request->path(), $m) ? $m[1] : null;
    }

    private static function elapsedMs(Request $request): int
    {
        $start = defined('LARAVEL_START') ? LARAVEL_START : (float) $request->server('REQUEST_TIME_FLOAT', microtime(true));

        return max(0, (int) round((microtime(true) - $start) * 1000));
    }
}
