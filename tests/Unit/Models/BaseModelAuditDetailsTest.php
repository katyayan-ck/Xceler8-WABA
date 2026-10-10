<?php

namespace Tests\Unit\Models;

use App\Models\CRM\Campaign;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * BUG-184 (DEC-070): the audit helpers name the acting user (users have no `name` column; `display_name` is the
 * accessor), and fall back to "System" only when nobody is recorded.
 */
class BaseModelAuditDetailsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_creation_details_name_the_user_who_created_the_record(): void
    {
        $user = User::role('superadmin')->firstOrFail();
        $this->app['auth']->guard('backpack')->setUser($user);

        $record = Campaign::withoutDataScope()->create(['name' => 'Audit test', 'activity_code' => 'TEST', 'start_date' => '2026-10-01', 'end_date' => '2026-10-31',
            'branch_code' => '', 'location_code' => '', 'segment_code' => '', 'model_code' => '',
            'created_by' => $user->id,   // tests run in the console, where BaseModel stamps no actor (lite: campaigns stand in for bookings)
        ]);

        $details = $record->fresh()->getCreationDetails();
        $this->assertSame($user->id, (int) $details['created_by_id']);
        $this->assertSame($user->display_name, $details['created_by_name']);
    }

    public function test_a_record_without_an_actor_reads_system(): void
    {
        $record = new Campaign(['name' => 'Audit test']);

        $this->assertNull($record->created_by);
        $this->assertSame('System', $record->getCreationDetails()['created_by_name']);
    }
}
