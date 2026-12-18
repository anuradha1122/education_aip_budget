<?php

namespace Tests\Feature;

use App\Services\BudgetReportProgrammeDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class BudgetReportProgrammeDataServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_loads_approved_programmes_for_requested_assignments(): void
    {
        [$first, $second, $outside] = $this->assignments();

        $completed = $this->estimate($first, 'Completed', 'approved');
        $held = $this->estimate($first, 'Held', 'approved');

        $this->estimate($first, 'Draft estimate', 'draft');
        $this->estimate($outside, 'Outside selection', 'approved');

        DB::table('programme_actuals')->insert([
            [
                'estimate_id' => $completed,
                'status' => 'approved',
                'teachers' => 25,
                'students' => 0,
                'expenditure_amount' => '1000.00',
                'stationery_amount' => '100.00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'estimate_id' => $held,
                'status' => 'draft',
                'teachers' => 50,
                'students' => null,
                'expenditure_amount' => '200.00',
                'stationery_amount' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $result = app(BudgetReportProgrammeDataService::class)
            ->forAssignments([$first, $second, $first]);

        $this->assertCount(2, $result);
        $this->assertArrayNotHasKey($outside, $result);
        $this->assertSame([], $result[$second]);
        $this->assertCount(2, $result[$first]);

        $this->assertSame('Completed', $result[$first][0]['title']);
        $this->assertSame('50000', $result[$first][0]['estimate_total_cents']);
        $this->assertSame('actual_recorded', $result[$first][0]['balance_status']);
        $this->assertSame(25, $result[$first][0]['actual']['teachers']);
        $this->assertSame(0, $result[$first][0]['actual']['students']);
        $this->assertEquals(
            1000,
            (float) $result[$first][0]['actual']['expenditure_amount']
        );

        $this->assertSame('Held', $result[$first][1]['title']);
        $this->assertSame('held', $result[$first][1]['balance_status']);
        $this->assertNull($result[$first][1]['actual']);
    }

    public function test_it_handles_an_empty_list_and_rejects_invalid_ids(): void
    {
        $service = app(BudgetReportProgrammeDataService::class);

        $this->assertSame([], $service->forAssignments([]));

        $this->expectException(InvalidArgumentException::class);

        $service->forAssignments([0]);
    }

    public function test_it_returns_reporting_dates_and_inclusive_days(): void
    {
        [$assignment] = $this->assignments();

        $estimate = $this->estimate(
            $assignment,
            'Programme with reporting fields',
            'approved'
        );

        DB::table('estimates')
            ->where('id', $estimate)
            ->update([
                'form_data' => json_encode([
                    'total_in_cents' => '50000',
                    'programme_start_date' => '2027-03-01',
                    'programme_end_date' => '2027-03-03',
                    'planned_participants' => [
                        'teachers' => '25',
                        'students' => '0',
                        'isas' => null,
                    ],
                ], JSON_THROW_ON_ERROR),
            ]);

        $result = app(BudgetReportProgrammeDataService::class)
            ->forAssignments([$assignment]);

        $programme = $result[$assignment][0];

        $this->assertSame('2027-03-01', $programme['programme_start_date']);
        $this->assertSame('2027-03-03', $programme['programme_end_date']);
        $this->assertSame(3, $programme['programme_days']);
        $this->assertSame('25', $programme['planned_participants']['teachers']);
        $this->assertSame('0', $programme['planned_participants']['students']);
        $this->assertNull($programme['planned_participants']['isas']);
    }

    private function assignments(): array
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
            'code' => 'REPORT-OFF',
            'name' => 'Report Office',
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ids = [];

        foreach (['101', '102', '103'] as $number) {
            $activity = DB::table('aip_activities')->insertGetId([
                'financial_year_id' => $year,
                'activity_number' => $number,
                'description' => 'Activity '.$number,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ids[] = DB::table('aip_activity_offices')->insertGetId([
                'aip_activity_id' => $activity,
                'office_id' => $office,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $ids;
    }

    private function estimate(
        int $assignmentId,
        string $title,
        string $status
    ): int {
        return DB::table('estimates')->insertGetId([
            'title' => $title,
            'aip_activity_office_id' => $assignmentId,
            'draft_status' => $status,
            'form_data' => json_encode([
                'document_date' => '2027-02-01',
                'event_dates' => '2027-03-01',
                'location' => 'Test venue',
                'fund' => 'PF',
                'vote' => '001',
                'total_in_cents' => '50000',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}