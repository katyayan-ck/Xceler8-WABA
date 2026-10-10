<?php

namespace Tests\Feature\Api;

use App\Models\IAM\DeviceSession;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * To-do 1.3 (DEC-098 format): `data` is always an object — a list answers as `data.items` (an empty list as
 * `data.items: []`), and empty `data` / `meta` are `{}`, never `[]`.
 */
class ApiListShapeTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array<string, string> */
    private function headers(): array
    {
        $user = User::create(['username' => 'app_'.uniqid(), 'password' => bcrypt('password'), 'user_type' => 'Emp', 'is_active' => 1]);
        $user->givePermissionTo('utl.docs.vw');
        $session = DeviceSession::query()->create(['user_id' => $user->id, 'device_id' => 'zq-'.uniqid(), 'device_name' => 'test', 'platform' => 'android', 'last_active_at' => now()]);

        return ['Authorization' => 'Bearer '.$user->createToken('test', ['device_id:'.$session->device_id])->plainTextToken];
    }

    public function test_a_list_answers_as_data_items_and_empty_meta_is_an_object(): void
    {
        $response = $this->getJson('/api/v1/docs/my', $this->headers())->assertOk()->assertJsonPath('data.items', []);
        $this->assertStringContainsString('"meta":{}', $response->getContent(), 'empty meta is an object');
    }

    public function test_a_failure_carries_an_empty_data_object(): void
    {
        $this->assertStringContainsString('"data":{}', $this->getJson('/api/v1/auth/me')->assertUnauthorized()->getContent());
    }
}
