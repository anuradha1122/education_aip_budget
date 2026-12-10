<?php

namespace Tests\Feature;

use App\Services\ActivityBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ActivityHoldBalanceTest extends TestCase
{
    use RefreshDatabase;

    private function createAssignment(): int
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
            'code' => 'HOLD-TEST',
            'name' => 'Hold Test Office',
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => '101',
            'description' => 'Hold test activity',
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
            'amount' => '100000.00',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $assignment;
    }

    private function createEstimate(
        int $assignment,
        string $status,
        string $totalInCents
    ): int {
        return DB::table('estimates')->insertGetId([
            'title' => 'Test estimate',
            'aip_activity_office_id' => $assignment,
            'draft_status' => $status,
            'form_data' => json_encode([
                'total_in_cents' => $totalInCents,
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_approved_estimate_is_held_until_actuals_are_recorded(): void
    {
        $assignment = $this->createAssignment();

        // Rs. 30,000 is held.
        $this->createEstimate($assignment, 'approved', '3000000');

        // Drafts and submitted estimates do not hold funds.
        $this->createEstimate($assignment, 'draft', '1000000');
        $this->createEstimate($assignment, 'submitted', '1500000');

        $balance = app(ActivityBalanceService::class)
            ->forAssignment($assignment);

        $this->assertSame(10000000, $balance['allocation_cents']);
        $this->assertSame(0, $balance['expenditure_cents']);
        $this->assertSame(3000000, $balance['held_cents']);
        $this->assertSame(7000000, $balance['available_cents']);
    }

    public function test_recorded_actuals_replace_the_estimate_hold(): void
    {
        $assignment = $this->createAssignment();

        $estimate = $this->createEstimate(
            $assignment,
            'approved',
            '3000000'
        );

        DB::table('programme_actuals')->insert([
            'estimate_id' => $estimate,
            'status' => 'approved',
            'expenditure_amount' => '24000.00',
            'stationery_amount' => '1000.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $balance = app(ActivityBalanceService::class)
            ->forAssignment($assignment);

        // Rs. 25,000 actual replaces the Rs. 30,000 hold.
        $this->assertSame(2500000, $balance['expenditure_cents']);
        $this->assertSame(0, $balance['held_cents']);
        $this->assertSame(7500000, $balance['available_cents']);
    }

    public function test_draft_actuals_do_not_release_the_hold(): void
    {
        $assignment = $this->createAssignment();

        $estimate = $this->createEstimate(
            $assignment,
            'approved',
            '3000000'
        );

        DB::table('programme_actuals')->insert([
            'estimate_id' => $estimate,
            'status' => 'draft',
            'expenditure_amount' => '20000.00',
            'stationery_amount' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $balance = app(ActivityBalanceService::class)
            ->forAssignment($assignment);

        $this->assertSame(0, $balance['expenditure_cents']);
        $this->assertSame(3000000, $balance['held_cents']);
        $this->assertSame(7000000, $balance['available_cents']);
    }
}