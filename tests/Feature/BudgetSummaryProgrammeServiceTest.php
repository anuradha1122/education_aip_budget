<?php

namespace Tests\Feature;

use App\Services\BudgetSummaryProgrammeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BudgetSummaryProgrammeServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_approved_estimates_and_recorded_actuals(): void
    {
        $assignment = $this->assignment();

        $held = $this->estimate(
            $assignment,
            'Held estimate',
            '300000',
            'approved'
        );

        $completed = $this->estimate(
            $assignment,
            'Completed estimate',
            '200000',
            'approved'
        );

        $this->estimate(
            $assignment,
            'Draft estimate',
            '100000',
            'draft'
        );

        DB::table('programme_actuals')->insert([
            'estimate_id' => $completed,
            'status' => 'approved',
            'teachers' => 25,
            'students' => 0,
            'isas' => null,
            'principals' => 2,
            'officers' => 3,
            'non_academic' => null,
            'community' => 4,
            'expenditure_amount' => '1000.00',
            'stationery_amount' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $result = app(BudgetSummaryProgrammeService::class)
            ->forAssignment($assignment);

        $this->assertCount(2, $result);

        $this->assertSame($held, $result[0]['estimate_id']);
        $this->assertSame('300000', $result[0]['estimate_total_cents']);
        $this->assertSame('held', $result[0]['balance_status']);
        $this->assertNull($result[0]['actual']);

        $this->assertSame($completed, $result[1]['estimate_id']);
        $this->assertSame('actual_recorded', $result[1]['balance_status']);
        $this->assertSame(25, $result[1]['actual']['teachers']);
        $this->assertSame(0, $result[1]['actual']['students']);
        $this->assertNull($result[1]['actual']['isas']);
        $this->assertSame(2, $result[1]['actual']['principals']);
        $this->assertSame(3, $result[1]['actual']['officers']);
        $this->assertNull($result[1]['actual']['non_academic']);
        $this->assertSame(4, $result[1]['actual']['community']);
        $this->assertEquals(
            1000,
            (float) $result[1]['actual']['expenditure_amount']
        );
        $this->assertNull($result[1]['actual']['stationery_amount']);
    }

    public function test_draft_actuals_are_not_treated_as_recorded(): void
    {
        $assignment = $this->assignment();

        $estimate = $this->estimate(
            $assignment,
            'Approved estimate',
            '100000',
            'approved'
        );

        DB::table('programme_actuals')->insert([
            'estimate_id' => $estimate,
            'status' => 'draft',
            'teachers' => 20,
            'expenditure_amount' => '100.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $result = app(BudgetSummaryProgrammeService::class)
            ->forAssignment($assignment);

        $this->assertCount(1, $result);
        $this->assertSame('held', $result[0]['balance_status']);
        $this->assertNull($result[0]['actual']);
    }

    private function assignment(): int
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
            'code' => 'OFF-A',
            'name' => 'Office A',
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => '101',
            'description' => 'Test activity',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('aip_activity_offices')->insertGetId([
            'aip_activity_id' => $activity,
            'office_id' => $office,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function estimate(
        int $assignment,
        string $title,
        string $totalCents,
        string $status
    ): int {
        return DB::table('estimates')->insertGetId([
            'title' => $title,
            'aip_activity_office_id' => $assignment,
            'draft_status' => $status,
            'form_data' => json_encode([
                'total_in_cents' => $totalCents,
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}