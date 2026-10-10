<?php

namespace Tests\Feature\Console;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** `waba:admin` creates the WhatsApp team's superadmin account, and a second run resets its password. */
class CreateWabaAdminTest extends TestCase
{
    use DatabaseTransactions;

    public function test_it_creates_a_superadmin_and_a_rerun_resets_the_password(): void
    {
        $name = 'waba-test-'.uniqid();

        $this->artisan('waba:admin', ['--username' => $name, '--password' => 'first-pass-1'])->assertSuccessful();
        $user = User::where('username', $name)->firstOrFail();
        $this->assertTrue($user->hasRole('superadmin'));
        $this->assertTrue(Hash::check('first-pass-1', $user->password));

        $this->artisan('waba:admin', ['--username' => $name, '--password' => 'second-pass-2'])->assertSuccessful();
        $this->assertTrue(Hash::check('second-pass-2', $user->refresh()->password));
        $this->assertSame(1, User::where('username', $name)->count());
    }

    public function test_a_short_password_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        $this->artisan('waba:admin', ['--username' => 'waba-short-'.uniqid(), '--password' => 'short']);
    }
}
