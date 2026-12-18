<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SubjectSummaryAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_regular_user_cannot_access_the_report(): void
    {
        $this->get('/subject-summary')
            ->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())
            ->get('/subject-summary')
            ->assertForbidden();
    }

    public function test_system_and_provincial_admins_can_report_across_offices(): void
    {
        $data = $this->fixtures();

        $systemAdmin = User::factory()->create();
        $systemAdmin->forceFill(['is_admin' => true])->save();

        $provinceAdmin = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $provinceAdmin->id,
            'role' => 'provincial_admin',
            'office_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([
            [$systemAdmin, 'system_admin'],
            [$provinceAdmin, 'provincial_admin'],
        ] as [$user, $role]) {
            $this->actingAs($user)
                ->get($this->url($data))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('subject-summary/index')
                    ->where('scopeRole', $role)
                    ->has('report.offices', 2)
                    ->where('report.totals.activity_count', 3)
                    ->where('report.totals.allocation_cents', '60000')
                    ->where('report.totals.available_cents', '60000')
                );
        }
    }

    public function test_zonal_admin_receives_only_own_office_and_totals(): void
    {
        $data = $this->fixtures();
        $user = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $user->id,
            'role' => 'zonal_admin',
            'office_id' => $data['office_a'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // A supplied office_id must not override the server-side scope.
        $url = $this->url($data).'&office_id='.$data['office_b'];

        $this->actingAs($user)
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('subject-summary/index')
                ->where('scopeRole', 'zonal_admin')
                ->has('report.offices', 1)
                ->where(
                    'report.offices.0.office_id',
                    $data['office_a']
                )
                ->where('report.totals.activity_count', 2)
                ->where('report.totals.allocation_cents', '30000')
                ->where('report.totals.available_cents', '30000')
            );
    }

    public function test_subject_director_receives_only_own_assignments_and_totals(): void
    {
        $data = $this->fixtures();
        $user = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $user->id,
            'role' => 'subject_director',
            'office_id' => $data['office_a'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('user_officer_links')->insert([
            'user_id' => $user->id,
            'officer_id' => $data['officer_a'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Supplied scope values must not override the logged-in officer.
        $url = $this->url($data)
            .'&office_id='.$data['office_b']
            .'&officer_id='.$data['officer_b'];

        $this->actingAs($user)
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('subject-summary/index')
                ->where('scopeRole', 'subject_director')
                ->has('report.offices', 1)
                ->where(
                    'report.offices.0.office_id',
                    $data['office_a']
                )
                ->has('report.offices.0.activities', 1)
                ->where(
                    'report.offices.0.activities.0.activity_number',
                    '101'
                )
                ->where('report.totals.activity_count', 1)
                ->where('report.totals.allocation_cents', '10000')
                ->where('report.totals.available_cents', '10000')
            );
    }

    private function fixtures(): array
    {
        $year = DB::table('financial_years')->insertGetId([
            'year' => 2027,
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'is_closed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $subject = DB::table('subjects')->insertGetId([
            'office_id' => null,
            'code' => 'SCI',
            'name' => 'Science',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $officeA = $this->office('A');
        $officeB = $this->office('B');

        $designation = DB::table('designations')->insertGetId([
            'code' => 'DIR',
            'name' => 'Director',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $officerA = $this->officer($officeA, $designation, 'A');
        $officerA2 = $this->officer($officeA, $designation, 'A2');
        $officerB = $this->officer($officeB, $designation, 'B');

        $this->assignment(
            $year,
            $officeA,
            $subject,
            $officerA,
            '101',
            '100.00'
        );

        $this->assignment(
            $year,
            $officeA,
            $subject,
            $officerA2,
            '102',
            '200.00'
        );

        $this->assignment(
            $year,
            $officeB,
            $subject,
            $officerB,
            '103',
            '300.00'
        );

        return [
            'year' => $year,
            'subject' => $subject,
            'office_a' => $officeA,
            'office_b' => $officeB,
            'officer_a' => $officerA,
            'officer_b' => $officerB,
        ];
    }

    private function url(array $data): string
    {
        return '/subject-summary?'.http_build_query([
            'subject_id' => $data['subject'],
            'financial_year_id' => $data['year'],
        ]);
    }

    private function office(string $suffix): int
    {
        return DB::table('offices')->insertGetId([
            'code' => 'OFF-'.$suffix,
            'name' => 'Office '.$suffix,
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function officer(
        int $office,
        int $designation,
        string $suffix
    ): int {
        return DB::table('officers')->insertGetId([
            'office_id' => $office,
            'designation_id' => $designation,
            'name' => 'Officer '.$suffix,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function assignment(
        int $year,
        int $office,
        int $subject,
        int $officer,
        string $number,
        string $allocation
    ): void {
        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => $number,
            'description' => 'Activity '.$number,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $link = DB::table('aip_activity_offices')->insertGetId([
            'aip_activity_id' => $activity,
            'office_id' => $office,
            'subject_id' => $subject,
            'officer_id' => $officer,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('aip_allocations')->insert([
            'aip_activity_office_id' => $link,
            'amount' => $allocation,
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}