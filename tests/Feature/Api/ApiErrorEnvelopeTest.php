<?php

namespace Tests\Feature\Api;

use App\Enums\ErrorCodeEnum;
use App\Exceptions\DomainException;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\Concerns\ApiFormatAssertions;
use Tests\TestCase;

/**
 * DEC-097 / DEC-098 (was DEC-085): every answer on api/* — success, not signed in, unknown route, wrong method, crash,
 * business error — is the project response format with the route's MMPPAAR code; a 5xx shows the request id and never
 * the internals; business messages come from resources/lang/en/errors.php.
 */
class ApiErrorEnvelopeTest extends TestCase
{
    use ApiFormatAssertions;

    public function test_an_unauthenticated_call_gets_the_format_with_the_route_code(): void
    {
        $response = $this->assertApiError($this->getJson('/api/v1/auth/me'), 401, 'AUTH_UNAUTHORIZED');

        $this->assertSame(2002010, $response->json('project_response_code'));   // IAM 20 · AUTH 02 · VIEW 01 · unauthenticated 0
        $this->assertSame('IAM.AUTH.VIEW.UNAUTHENTICATED', $response->json('project_response_key'));
        $this->assertSame(['auth/me', 'get', 'v1', 'Failed'], [$response->json('api'), $response->json('method'), $response->json('api_version'), $response->json('status')]);
    }

    public function test_unknown_routes_and_wrong_methods_get_the_format(): void
    {
        $missing = $this->assertApiError($this->getJson('/api/v1/no-such-endpoint'), 404, 'RESOURCE_NOT_FOUND');
        $this->assertSame(['no-such-endpoint', 2301014], [$missing->json('api'), $missing->json('project_response_code')]);
        $missing->assertJsonMissingPath('trace');

        $this->assertApiError($this->deleteJson('/api/v1/auth/me'), 400, 'REQUEST_METHOD_NOT_ALLOWED');
    }

    public function test_a_crash_shows_the_request_id_and_no_internals(): void
    {
        config(['app.debug' => false]);
        Route::middleware('api')->get('api/test-envelope-crash', fn () => throw new RuntimeException('SQLSTATE[42S02] secret_table'));

        $response = $this->assertApiError($this->getJson('/api/test-envelope-crash'), 500, 'SYSTEM_ERROR');
        $response->assertJsonMissingPath('meta.debug');
        $this->assertSame('Failed', $response->json('status'));
        $this->assertStringNotContainsString('secret_table', (string) $response->getContent());
    }

    public function test_a_domain_exception_uses_its_code_and_message(): void
    {
        Route::middleware('api')->get('api/test-envelope-domain', fn () => throw new DomainException('', ErrorCodeEnum::POST_OCCUPIED));

        $response = $this->assertApiError($this->getJson('/api/test-envelope-domain'), 422, 'POST_OCCUPIED');
        $this->assertSame(__('errors.POST_OCCUPIED'), $response->json('errors.0.message'));
    }

    public function test_a_business_error_carries_the_route_code_and_empty_lists(): void
    {
        $response = $this->assertApiError($this->postJson('/api/v1/auth/request-otp', ['mobile' => '6000000001']), 404, 'AUTH_USER_NOT_FOUND');
        $this->assertSame(2002404, $response->json('project_response_code'));
        $this->assertSame([], $response->json('warnings'));
        $this->assertNull($response->json('sync_timestamp'));
    }

    public function test_every_code_has_a_message_in_the_language_file(): void
    {
        foreach (ErrorCodeEnum::cases() as $code) {
            $this->assertTrue(trans()->has('errors.'.$code->value), "{$code->value} has no line in resources/lang/en/errors.php");
        }
        $this->assertSame(422, ErrorCodeEnum::VALIDATION_FAILED->statusCode());
    }

    public function test_web_requests_keep_their_branded_pages(): void
    {
        $this->get('/no-such-page-anywhere')->assertStatus(404)->assertHeader('content-type', 'text/html; charset=utf-8');
    }
}
