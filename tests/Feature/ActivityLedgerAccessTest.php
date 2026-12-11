<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ActivityLedgerAccessTest extends TestCase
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

        DB::table('aip_allocations')->insert([
            'aip_activity_office_id' => $assignment,
            'amount' => '100000.00',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('estimates')->insert([
            [
                'title' => 'Approved '.$code,
                'aip_activity_office_id' => $assignment,
                'draft_status' => 'approved',
                'form_data' => json_encode([
                    'total_in_cents' => '3000000',
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'title' => 'Draft '.$code,
                'aip_activity_office_id' => $assignment,
                'draft_status' => 'draft',
                'form_data' => json_encode([
                    'total_in_cents' => '500000',
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ],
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

    public function test_provincial_and_system_admins_can_view_all_offices(): void
    {
        $data = $this->createTestData();

        $this->actingAs($data['provincial_admin'])
            ->get('/activity-ledger')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('activity-ledger/index')
                ->has('assignments.data', 2)
            );

        $this->get('/activity-ledger/'.$data['zone']['assignment'])
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('activity-ledger/show')
                ->where('ledger.assignment.office_code', 'ZONE-A')
                ->where('ledger.balance.allocation_cents', '10000000')
                ->where('ledger.balance.held_cents', '3000000')
                ->where('ledger.balance.available_cents', '7000000')
                ->has('ledger.estimates', 1)
                ->where(
                    'ledger.estimates.0.title',
                    'Approved ZONE-A'
                )
            );

        $this->actingAs($data['system_admin'])
            ->get('/activity-ledger')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('assignments.data', 2)
            );

        $this->get('/activity-ledger/'.$data['province']['assignment'])
            ->assertOk();

        $this->get('/activity-ledger/'.$data['zone']['assignment'])
            ->assertOk();
    }

    public function test_zonal_admin_can_view_only_own_office(): void
    {
        $data = $this->createTestData();

        $this->actingAs($data['zone']['admin'])
            ->get('/activity-ledger')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('assignments.data', 1)
                ->where(
                    'assignments.data.0.id',
                    $data['zone']['assignment']
                )
            );

        $this->get('/activity-ledger/'.$data['zone']['assignment'])
            ->assertOk();

        $this->get('/activity-ledger/'.$data['province']['assignment'])
            ->assertNotFound();
    }

    public function test_director_can_view_only_assigned_activity(): void
    {
        $data = $this->createTestData();

        $this->actingAs($data['zone']['director'])
            ->get('/activity-ledger')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('assignments.data', 1)
                ->where(
                    'assignments.data.0.id',
                    $data['zone']['assignment']
                )
            );

        $this->get('/activity-ledger/'.$data['zone']['assignment'])
            ->assertOk();

        $this->get('/activity-ledger/'.$data['province']['assignment'])
            ->assertNotFound();
    }

    public function test_guest_and_regular_user_cannot_access_ledger(): void
    {
        $data = $this->createTestData();

        $this->get('/activity-ledger')
            ->assertRedirect(route('login'));

        $this->get('/activity-ledger/'.$data['zone']['assignment'])
            ->assertRedirect(route('login'));

        $regularUser = User::factory()->create();

        $this->actingAs($regularUser)
            ->get('/activity-ledger')
            ->assertForbidden();

        $this->get('/activity-ledger/'.$data['zone']['assignment'])
            ->assertForbidden();
    }
}