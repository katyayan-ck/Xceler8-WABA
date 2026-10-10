<?php

namespace Tests\Concerns;

use Illuminate\Testing\TestResponse;

/**
 * Assertions for the project API response format (DEC-097 / DEC-098, `App\Support\ResponseCodes\ApiResponse`).
 */
trait ApiFormatAssertions
{
    /** Every top-level key, in order. */
    protected const API_KEYS = ['api', 'method', 'api_version', 'http_response_code', 'status', 'project_response_code', 'project_response_key',
        'project_response_message', 'data', 'errors', 'warnings', 'meta', 'request_id', 'timestamp', 'time_taken', 'sync_timestamp'];

    /** The format's shape and its HTTP / status / code consistency. */
    protected function assertApiFormat(TestResponse $response, ?int $code = null): TestResponse
    {
        $body = $response->json();
        $this->assertSame(self::API_KEYS, array_keys($body), 'the project API format, keys in order');
        $this->assertSame($response->status(), $body['http_response_code']);
        $this->assertContains($body['status'], ['Success', 'Failed', 'Timeout']);
        $this->assertMatchesRegularExpression('/^\d{7}$/', (string) $body['project_response_code']);
        $this->assertMatchesRegularExpression('/^[A-Z0-9_]+\.[A-Z0-9_]+\.[A-Z0-9_]+\.[A-Z_]+$/', $body['project_response_key']);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{8}$/', $body['request_id']);
        $this->assertIsArray($body['data']);
        $this->assertIsArray($body['errors']);
        $this->assertIsInt($body['time_taken']);
        if ($code !== null) {
            $this->assertSame($code, $body['project_response_code']);
        }

        return $response;
    }

    /** A successful answer (status Success, no errors). */
    protected function assertApiSuccess(TestResponse $response, ?int $code = null): TestResponse
    {
        $this->assertApiFormat($response, $code);
        $this->assertSame('Success', $response->json('status'));
        $this->assertSame([], $response->json('errors'));

        return $response;
    }

    /** A failed answer with this HTTP code whose `errors` include this error code. */
    protected function assertApiError(TestResponse $response, int $http, ?string $errorCode = null): TestResponse
    {
        $response->assertStatus($http);
        $this->assertApiFormat($response);
        $this->assertNotSame('Success', $response->json('status'));
        if ($errorCode !== null) {
            $this->assertContains($errorCode, array_column($response->json('errors'), 'code'), "errors contain {$errorCode}");
        }

        return $response;
    }

    /** A validation answer naming these fields. */
    protected function assertApiFieldErrors(TestResponse $response, string ...$fields): TestResponse
    {
        $this->assertApiError($response, 422);
        foreach ($fields as $field) {
            $this->assertContains($field, array_column($response->json('errors'), 'field'), "errors name the field {$field}");
        }

        return $response;
    }
}
