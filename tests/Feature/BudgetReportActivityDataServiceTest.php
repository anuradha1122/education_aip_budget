<?php

namespace Tests\Feature;

use App\Services\BudgetReportActivityDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class BudgetReportActivityDataServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_loads_activity_and_funding_details_for_requested_assignments(): void
    {
        $year = DB::table('financial_years')->insertGetId([
            'year' => 2027,
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'is_closed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $office = DB::table('offices')->insertGetId([
            'code' => 'OFF-REPORT',
            'name' => 'Report Office',
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $first = $this->assignment($year, $office, '101');
        $second = $this->assignment($year, $office, '102');
        $outside = $this->assignment($year, $office, '103');

        $fund = DB::table('funds')->insertGetId([
            'code' => 'PF',
            'name' => 'Provincial Fund',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $vote = DB::table('votes')->insertGetId([
            'code' => '001',
            'description' => 'Test vote',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('aip_activity_funding_entries')->insert([
            'aip_activity_id' => $first['activity_id'],
            'fund_id' => $fund,
            'vote_id' => $vote,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $result = app(BudgetReportActivityDataService::class)
            ->forAssignments([
                $first['assignment_id'],
                $second['assignment_id'],
                $first['assignment_id'],
            ]);

        $this->assertCount(2, $result);
        $this->assertArrayNotHasKey($outside['assignment_id'], $result);

        $firstResult = $result[$first['assignment_id']];

        $this->assertSame('101', $firstResult['activity_number']);
        $this->assertSame('Activity 101', $firstResult['activity_description']);
        $this->assertSame('OFF-REPORT', $firstResult['office_code']);
        $this->assertNull($firstResult['subject_code']);
        $this->assertNull($firstResult['officer_name']);

        $this->assertCount(1, $firstResult['funding_entries']);
        $this->assertSame('PF', $firstResult['funding_entries'][0]['fund_code']);
        $this->assertSame('001', $firstResult['funding_entries'][0]['vote_code']);

        $secondResult = $result[$second['assignment_id']];

        $this->assertSame('102', $secondResult['activity_number']);
        $this->assertSame([], $secondResult['funding_entries']);
    }

    public function test_it_handles_an_empty_list_and_rejects_invalid_ids(): void
    {
        $service = app(BudgetReportActivityDataService::class);

        $this->assertSame([], $service->forAssignments([]));

        $this->expectException(InvalidArgumentException::class);

        $service->forAssignments([0]);
    }

    private function assignment(
        int $year,
        int $office,
        string $number
    ): array {
        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => $number,
            'description' => 'Activity '.$number,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $assignment = DB::table('aip_activity_offices')->insertGetId([
            'aip_activity_id' => $activity,
            'office_id' => $office,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'activity_id' => $activity,
            'assignment_id' => $assignment,
        ];
    }
}