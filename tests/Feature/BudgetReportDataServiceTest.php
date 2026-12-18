<?php

namespace Tests\Feature;

use App\Services\BudgetReportDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BudgetReportDataServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_activity_allocation_is_not_duplicated_for_two_programmes(): void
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

        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => '101',
            'description' => 'Test activity',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $assignment = DB::table('aip_activity_offices')->insertGetId([
            'aip_activity_id' => $activity,
            'office_id' => $office,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('aip_allocations')->insert([
            'aip_activity_office_id' => $assignment,
            'amount' => '1000.00',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $completed = $this->estimate(
            $assignment,
            'Completed programme',
            '20000'
        );

        $this->estimate(
            $assignment,
            'Held programme',
            '30000'
        );

        DB::table('programme_actuals')->insert([
            'estimate_id' => $completed,
            'status' => 'approved',
            'teachers' => 10,
            'expenditure_amount' => '100.00',
            'stationery_amount' => '50.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $report = app(BudgetReportDataService::class)
            ->forYear($year, null, $office);

        $this->assertSame(1, $report['totals']['activity_count']);
        $this->assertSame('100000', $report['totals']['allocation_cents']);
        $this->assertSame('15000', $report['totals']['expenditure_cents']);
        $this->assertSame('30000', $report['totals']['held_cents']);
        $this->assertSame('55000', $report['totals']['available_cents']);

        $this->assertCount(1, $report['offices']);
        $this->assertCount(1, $report['offices'][0]['activities']);

        $row = $report['offices'][0]['activities'][0];

        $this->assertSame(
            [
                'PF' => null,
                'WB' => null,
                'ADB' => null,
            ],
            $row['subject_fund_balances']
        );

        $this->assertSame($assignment, $row['assignment_id']);
        $this->assertSame('101', $row['details']['activity_number']);
        $this->assertCount(2, $row['programmes']);
        $this->assertSame('actual_recorded', $row['programmes'][0]['balance_status']);
        $this->assertSame('held', $row['programmes'][1]['balance_status']);
    }

    private function estimate(
        int $assignment,
        string $title,
        string $totalCents
    ): int {
        return DB::table('estimates')->insertGetId([
            'title' => $title,
            'aip_activity_office_id' => $assignment,
            'draft_status' => 'approved',
            'form_data' => json_encode([
                'total_in_cents' => $totalCents,
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}