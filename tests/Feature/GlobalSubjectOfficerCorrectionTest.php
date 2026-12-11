<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GlobalSubjectOfficerCorrectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_shared_subject_is_available_and_can_be_saved(): void
    {
        [$admin, $link, $officer, $subject] = $this->fixtures();

        $url = '/aip-activity-offices/'.$link.'/correct-officer';

        $this->actingAs($admin)
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('aip-activity-offices/correct-officer')
                ->has('pairs', 1)
                ->where('pairs.0.officer_id', $officer)
                ->where('pairs.0.subject_id', $subject)
            );

        $this->put($url, [
            'officer_id' => $officer,
            'subject_id' => $subject,
            'original_officer_id' => null,
            'original_subject_id' => null,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('aip_activity_offices', [
            'id' => $link,
            'officer_id' => $officer,
            'subject_id' => $subject,
        ]);

        $this->assertDatabaseHas('aip_activity_office_audit_events', [
            'aip_activity_office_id' => $link,
            'actor_id' => $admin->id,
            'action' => 'corrected',
        ]);
    }

    public function test_officer_from_another_office_is_rejected(): void
    {
        [$admin, $link, $officer, $subject, $otherOffice] = $this->fixtures();

        DB::table('officers')
            ->where('id', $officer)
            ->update(['office_id' => $otherOffice]);

        $url = '/aip-activity-offices/'.$link.'/correct-officer';

        $this->actingAs($admin)
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('pairs', 0));

        $this->put($url, [
            'officer_id' => $officer,
            'subject_id' => $subject,
            'original_officer_id' => null,
            'original_subject_id' => null,
        ])->assertSessionHasErrors('officer_id');

        $this->assertDatabaseHas('aip_activity_offices', [
            'id' => $link,
            'officer_id' => null,
            'subject_id' => null,
        ]);

        $this->assertDatabaseCount('aip_activity_office_audit_events', 0);
    }

    private function fixtures(): array
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $year = DB::table('financial_years')->insertGetId([
            'year' => 2032,
            'start_date' => '2032-01-01',
            'end_date' => '2032-12-31',
            'is_closed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $office = DB::table('offices')->insertGetId([
            'code' => 'OFF-A',
            'name' => 'Office A',
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $otherOffice = DB::table('offices')->insertGetId([
            'code' => 'OFF-B',
            'name' => 'Office B',
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $designation = DB::table('designations')->insertGetId([
            'code' => 'DES-01',
            'name' => 'Director',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $officer = DB::table('officers')->insertGetId([
            'office_id' => $office,
            'designation_id' => $designation,
            'name' => 'Officer A',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $subject = DB::table('subjects')->insertGetId([
            'office_id' => null,
            'code' => 'SHARED-01',
            'name' => 'Shared subject',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('officer_subject_assignments')->insert([
            'officer_id' => $officer,
            'subject_id' => $subject,
            'active_marker' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => '001',
            'description' => 'Activity',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $link = DB::table('aip_activity_offices')->insertGetId([
            'aip_activity_id' => $activity,
            'office_id' => $office,
            'subject_id' => null,
            'officer_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$admin, $link, $officer, $subject, $otherOffice];
    }
}