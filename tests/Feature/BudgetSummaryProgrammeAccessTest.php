<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BudgetSummaryProgrammeAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_provincial_admin_can_see_summary_across_offices(): void
    {
        $data = $this->fixtures();

        $province = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $province->id,
            'role' => 'provincial_admin',
            'office_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($province)
            ->get($this->url($data['year']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('subject-summary/index')
                ->has('report.offices', 2)
                ->where('report.offices.0.office_id', $data['office_a'])
                ->where('report.offices.0.activities.0.activity_number', '101')
                ->where('report.offices.0.totals.expenditure_cents', '10000')
                ->missing('report.offices.0.activities.0.programmes')
                ->where('report.offices.1.office_id', $data['office_b'])
                ->where('report.offices.1.activities.0.activity_number', '102')
                ->where('report.offices.1.totals.expenditure_cents', '10000')
                ->missing('report.offices.1.activities.0.programmes')
            );
    }

    public function test_zonal_admin_receives_only_own_office_summary(): void
    {
        $data = $this->fixtures();

        $zonal = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $zonal->id,
            'role' => 'zonal_admin',
            'office_id' => $data['office_a'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // A different office in the query must not expand access.
        $url = $this->url($data['year'])
            .'&office_id='.$data['office_b'];

        $response = $this->actingAs($zonal)->get($url);

        $response
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('subject-summary/index')
                ->has('report.offices', 1)
                ->where('report.offices.0.office_id', $data['office_a'])
                ->where('report.offices.0.activities.0.activity_number', '101')
                ->where('report.offices.0.totals.expenditure_cents', '10000')
                ->missing('report.offices.0.activities.0.programmes')
            );

        $response->assertDontSee('Programme B');
    }

    private function url(int $year): string
    {
        return '/subject-summary?'.http_build_query([
            'financial_year_id' => $year,
        ]);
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

        $officeA = $this->office('A');
        $officeB = $this->office('B');

        $this->activityWithActual(
            $year,
            $officeA,
            '101',
            'Programme A',
            10
        );

        $this->activityWithActual(
            $year,
            $officeB,
            '102',
            'Programme B',
            20
        );

        return [
            'year' => $year,
            'office_a' => $officeA,
            'office_b' => $officeB,
        ];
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

    private function activityWithActual(
        int $year,
        int $office,
        string $number,
        string $title,
        int $teachers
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
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('aip_allocations')->insert([
            'aip_activity_office_id' => $link,
            'amount' => '1000.00',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $estimate = DB::table('estimates')->insertGetId([
            'title' => $title,
            'aip_activity_office_id' => $link,
            'draft_status' => 'approved',
            'form_data' => json_encode([
                'total_in_cents' => '50000',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('programme_actuals')->insert([
            'estimate_id' => $estimate,
            'status' => 'approved',
            'teachers' => $teachers,
            'expenditure_amount' => '100.00',
            'stationery_amount' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}