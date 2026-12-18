<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardReportingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')
            ->assertRedirect(route('login'));
    }

    public function test_a_regular_user_does_not_receive_budget_totals(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('reporting', null)
                ->where('financialYears', [])
                ->where('selectedYearId', null)
                ->where('summary', null)
            );
    }

    public function test_system_admin_receives_scoped_totals_and_missing_allocation_is_unknown(): void
    {
        $data = $this->fixtures();

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('reporting.role', 'system_admin')
                ->where('selectedYearId', $data['open_year'])
                ->where('summary.totals.activity_count', 4)
                ->where('summary.totals.missing_allocation_count', 1)
                ->where('summary.totals.allocation_cents', null)
                ->where('summary.totals.available_cents', null)
            );
    }

    public function test_provincial_admin_can_report_across_offices(): void
    {
        $data = $this->fixtures();

        $province = $this->userWithRole('provincial_admin', null);

        $this->actingAs($province)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('reporting.role', 'provincial_admin')
                ->where('summary.totals.activity_count', 4)
                ->where('summary.totals.missing_allocation_count', 1)
                ->where('summary.totals.allocation_cents', null)
            );
    }

    public function test_zonal_admin_sees_only_their_office(): void
    {
        $data = $this->fixtures();

        $zonal = $this->userWithRole(
            'zonal_admin',
            $data['office_a']
        );

        $this->actingAs($zonal)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('reporting.role', 'zonal_admin')
                ->where('summary.totals.activity_count', 2)
                ->where('summary.totals.missing_allocation_count', 0)
                ->where('summary.totals.allocation_cents', '300000')
                ->where('summary.totals.available_cents', '300000')
            );
    }

    public function test_subject_director_sees_only_their_assigned_activity(): void
    {
        $data = $this->fixtures();

        $director = $this->userWithRole(
            'subject_director',
            $data['office_a']
        );

        DB::table('user_officer_links')->insert([
            'user_id' => $director->id,
            'officer_id' => $data['officer_a'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($director)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('reporting.role', 'subject_director')
                ->where('summary.totals.activity_count', 1)
                ->where('summary.totals.allocation_cents', '100000')
                ->where('summary.totals.available_cents', '100000')
            );
    }

    public function test_a_reporting_user_can_select_another_year(): void
    {
        $data = $this->fixtures();

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $this->actingAs($admin)
            ->get('/dashboard?financial_year_id='.$data['closed_year'])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('selectedYearId', $data['closed_year'])
                ->where('summary.totals.activity_count', 0)
            );

        $this->get('/dashboard?financial_year_id=999999')
            ->assertNotFound();
    }

    private function fixtures(): array
    {
        $openYear = $this->year(2027, false);
        $closedYear = $this->year(2028, true);

        $officeA = $this->office('A');
        $officeB = $this->office('B');

        $officerA = $this->officer($officeA, 'A');
        $officerOther = $this->officer($officeA, 'OTHER');

        $this->assignment(
            $openYear,
            $officeA,
            $officerA,
            '101',
            '1000.00'
        );

        $this->assignment(
            $openYear,
            $officeA,
            $officerOther,
            '102',
            '2000.00'
        );

        $this->assignment(
            $openYear,
            $officeB,
            null,
            '103',
            '3000.00'
        );

        // A missing allocation must not become a zero allocation.
        $this->assignment(
            $openYear,
            $officeB,
            null,
            '104',
            null
        );

        return [
            'open_year' => $openYear,
            'closed_year' => $closedYear,
            'office_a' => $officeA,
            'office_b' => $officeB,
            'officer_a' => $officerA,
        ];
    }

    private function year(int $year, bool $closed): int
    {
        return DB::table('financial_years')->insertGetId([
            'year' => $year,
            'start_date' => $year.'-01-01',
            'end_date' => $year.'-12-31',
            'is_closed' => $closed,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function office(string $suffix): int
    {
        return DB::table('offices')->insertGetId([
            'code' => 'DASH-'.$suffix,
            'name' => 'Dashboard Office '.$suffix,
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function officer(int $office, string $suffix): int
    {
        $designation = DB::table('designations')->insertGetId([
            'code' => 'DASH-'.$suffix,
            'name' => 'Dashboard Director '.$suffix,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('officers')->insertGetId([
            'office_id' => $office,
            'designation_id' => $designation,
            'name' => 'Dashboard Officer '.$suffix,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function assignment(
        int $year,
        int $office,
        ?int $officer,
        string $number,
        ?string $allocation
    ): void {
        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => $number,
            'description' => 'Dashboard activity '.$number,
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

        if ($allocation !== null) {
            DB::table('aip_allocations')->insert([
                'aip_activity_office_id' => $assignment,
                'amount' => $allocation,
                'revision' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function userWithRole(string $role, ?int $office): User
    {
        $user = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $user->id,
            'role' => $role,
            'office_id' => $office,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }
}