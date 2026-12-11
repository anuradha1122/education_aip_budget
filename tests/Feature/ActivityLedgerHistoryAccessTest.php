<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ActivityLedgerHistoryAccessTest extends TestCase
{
    use RefreshDatabase;

    private function createOfficeData(
        int $year,
        string $code,
        string $type,
        string $activityNumber
    ): array {
        $office = DB::table('offices')->insertGetId([
            'code' => $code,
            'name' => $code,
            'type' => $type,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $designation = DB::table('designations')->insertGetId([
            'code' => 'DIR-'.$code,
            'name' => 'Director',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $officer = DB::table('officers')->insertGetId([
            'office_id' => $office,
            'designation_id' => $designation,
            'name' => 'Officer '.$code,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => $activityNumber,
            'description' => 'Activity '.$code,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $assignment = DB::table('aip_activity_offices')->insertGetId([
            'aip_activity_id' => $activity,
            'office_id' => $office,
            'officer_id' => $officer,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $actor = User::factory()->create([
            'name' => 'Actor '.$code,
        ]);

        DB::table('aip_allocation_events')->insert([
            'aip_activity_office_id' => $assignment,
            'actor_id' => $actor->id,
            'old_amount' => null,
            'new_amount' => '100000.00',
            'reason' => null,
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $zonalAdmin = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $zonalAdmin->id,
            'role' => 'zonal_admin',
            'office_id' => $office,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $director = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $director->id,
            'role' => 'subject_director',
            'office_id' => $office,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('user_officer_links')->insert([
            'user_id' => $director->id,
            'officer_id' => $officer,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'assignment' => $assignment,
            'admin' => $zonalAdmin,
            'director' => $director,
        ];
    }

    private function createTestData(): array
    {
        $year = DB::table('financial_years')->insertGetId([
            'year' => 2027,
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'is_closed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $province = $this->createOfficeData(
            $year,
            'PDE',
            'provincial',
            '101'
        );

        $zone = $this->createOfficeData(
            $year,
            'ZONE-A',
            'zonal',
            '102'
        );

        $provincialAdmin = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $provincialAdmin->id,
            'role' => 'provincial_admin',
            'office_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $systemAdmin = User::factory()->create();
        $systemAdmin->forceFill(['is_admin' => true])->save();

        return [
            'province' => $province,
            'zone' => $zone,
            'provincial_admin' => $provincialAdmin,
            'system_admin' => $systemAdmin,
        ];
    }

    public function test_provincial_and_system_admins_can_view_other_office_history(): void
    {
        $data = $this->createTestData();

        $this->actingAs($data['provincial_admin'])
            ->get(
                '/activity-ledger/'.
                $data['zone']['assignment'].
                '/history'
            )
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('activity-ledger/history')
                ->where('assignment.office_code', 'ZONE-A')
                ->has('history.allocation_history', 1)
                ->where(
                    'history.allocation_history.0.actor_name',
                    'Actor ZONE-A'
                )
                ->has('history.actual_history', 0)
            );

        $this->actingAs($data['system_admin'])
            ->get(
                '/activity-ledger/'.
                $data['province']['assignment'].
                '/history'
            )
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('assignment.office_code', 'PDE')
                ->has('history.allocation_history', 1)
            );
    }

    public function test_zonal_admin_cannot_view_another_offices_history(): void
    {
        $data = $this->createTestData();

        $this->actingAs($data['zone']['admin'])
            ->get(
                '/activity-ledger/'.
                $data['zone']['assignment'].
                '/history'
            )
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('assignment.office_code', 'ZONE-A')
                ->has('history.allocation_history', 1)
            );

        $this->get(
            '/activity-ledger/'.
            $data['province']['assignment'].
            '/history'
        )->assertNotFound();
    }

    public function test_director_can_view_assigned_activity_history_only(): void
    {
        $data = $this->createTestData();

        $this->actingAs($data['zone']['director'])
            ->get(
                '/activity-ledger/'.
                $data['zone']['assignment'].
                '/history'
            )
            ->assertOk();

        $this->get(
            '/activity-ledger/'.
            $data['province']['assignment'].
            '/history'
        )->assertNotFound();
    }

    public function test_guest_and_regular_user_cannot_view_history(): void
    {
        $data = $this->createTestData();

        $url = '/activity-ledger/'.
            $data['zone']['assignment'].
            '/history';

        $this->get($url)
            ->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())
            ->get($url)
            ->assertForbidden();
    }
}