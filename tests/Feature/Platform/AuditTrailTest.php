<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Models\Vehicle\Segment;
use App\Services\Vehicle\SegmentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

/**
 * To-do S14 (DEC-108): masters are audited with the admin who changed them (BUG-239), secrets / stamps / person codes
 * never reach an audit, and System → Audit log shows the change to holders of `sys.audt.vw` only.
 */
class AuditTrailTest extends TestCase
{
    use DatabaseTransactions;

    /** Auditing is off for console runs (`audit.console`), which includes PHPUnit; admin-panel requests have it on. */
    protected function setUp(): void
    {
        parent::setUp();
        config(['audit.console' => true]);
    }

    private function admin(): User
    {
        return User::whereHas('roles', fn ($q) => $q->where('name', 'superadmin'))->firstOrFail();
    }

    public function test_a_master_change_is_audited_with_the_signed_in_admin_and_without_stamps(): void
    {
        $segment = Segment::query()->first() ?? $this->markTestSkipped('Needs a vehicle segment.');
        $admin = $this->admin();
        $this->actingAs($admin, 'backpack');

        $name = $segment->name.' X';
        app(SegmentService::class)->update($segment, ['name' => $name]);
        $saved = (string) $segment->fresh()->name;   // after the field's transform

        $audit = Audit::query()->where('auditable_type', Segment::class)->where('auditable_id', $segment->getKey())->latest('id')->firstOrFail();
        $this->assertSame((int) $admin->id, (int) $audit->user_id, 'BUG-239: the admin is the actor');
        $this->assertSame(User::class, $audit->user_type);
        $this->assertSame($saved, $audit->new_values['name'] ?? null);
        $this->assertArrayNotHasKey('updated_by', $audit->new_values);
    }

    public function test_user_audits_never_hold_passwords_person_codes_or_sign_in_stamps(): void
    {
        $user = User::query()->where('is_active', 1)->whereNotNull('person_code')->first() ?? $this->markTestSkipped('Needs a user.');
        $this->actingAs($this->admin(), 'backpack');

        $user->forceFill(['password' => bcrypt('Changed123'), 'last_login_at' => now(), 'user_type' => 'EMP'])->save();
        $user->forceFill(['person_code' => $user->person_code.'Z'])->save();

        $values = Audit::query()->where('auditable_type', User::class)->where('auditable_id', $user->id)->get()
            ->flatMap(fn (Audit $a) => array_keys(($a->old_values ?? []) + ($a->new_values ?? [])))->unique()->all();
        foreach (['password', 'person_code', 'last_login_at', 'remember_token'] as $secret) {
            $this->assertNotContains($secret, $values);
        }
    }

    public function test_every_listed_type_is_auditable(): void
    {
        foreach (array_keys(config('audit.viewer_types')) as $class) {
            $this->assertTrue(is_subclass_of($class, Auditable::class), "{$class} is listed in audit.viewer_types but not Auditable");
        }
    }
}
