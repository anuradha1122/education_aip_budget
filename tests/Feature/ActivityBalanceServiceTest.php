<?php

namespace Tests\Feature;

use App\Services\ActivityBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Illuminate\Validation\ValidationException;

class ActivityBalanceServiceTest extends TestCase
{
    use RefreshDatabase;

    private function createAssignment(): int
    {
        $now = now();

        $yearId = DB::table('financial_years')->insertGetId([
            'year' => 2027,
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'is_closed' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $officeId = DB::table('offices')->insertGetId([
            'code' => 'TEST-OFFICE',
            'name' => 'Test Office',
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $activityId = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $yearId,
            'activity_number' => '101',
            'description' => 'Test activity',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return DB::table('aip_activity_offices')->insertGetId([
            'aip_activity_id' => $activityId,
            'office_id' => $officeId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function addActuals(
        int $assignmentId,
        string $status,
        string $expenditure,
        ?string $stationery
    ): void {
        $now = now();

        $estimateId = DB::table('estimates')->insertGetId([
            'title' => 'Test estimate',
            'aip_activity_office_id' => $assignmentId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('programme_actuals')->insert([
            'estimate_id' => $estimateId,
            'status' => $status,
            'expenditure_amount' => $expenditure,
            'stationery_amount' => $stationery,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function test_balance_includes_approved_expenditure_and_stationery(): void
    {
        $assignmentId = $this->createAssignment();

        DB::table('aip_allocations')->insert([
            'aip_activity_office_id' => $assignmentId,
            'amount' => '100000.00',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->addActuals($assignmentId, 'approved', '30000.50', '1500.25');
        $this->addActuals($assignmentId, 'approved', '500.00', null);
        $this->addActuals($assignmentId, 'draft', '9000.00', '100.00');

        $balance = app(ActivityBalanceService::class)
            ->forAssignment($assignmentId);

        $this->assertSame(10000000, $balance['allocation_cents']);
        $this->assertSame(3200075, $balance['expenditure_cents']);
        $this->assertSame(6799925, $balance['available_cents']);
    }

    public function test_missing_allocation_keeps_balance_unknown(): void
    {
        $assignmentId = $this->createAssignment();

        $this->addActuals($assignmentId, 'approved', '500.00', '25.00');

        $balance = app(ActivityBalanceService::class)
            ->forAssignment($assignmentId);

        $this->assertNull($balance['allocation_cents']);
        $this->assertSame(52500, $balance['expenditure_cents']);
        $this->assertNull($balance['available_cents']);
    }

    public function test_amount_equal_to_available_balance_is_allowed(): void
    {
        $assignmentId = $this->createAssignment();

        DB::table('aip_allocations')->insert([
            'aip_activity_office_id' => $assignmentId,
            'amount' => '1000.00',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->addActuals($assignmentId, 'approved', '200.00', null);

        app(ActivityBalanceService::class)
            ->ensureWithinAvailable($assignmentId, 80000);

        $this->assertTrue(true);
    }

    public function test_amount_above_available_balance_is_rejected(): void
    {
        $assignmentId = $this->createAssignment();

        DB::table('aip_allocations')->insert([
            'aip_activity_office_id' => $assignmentId,
            'amount' => '1000.00',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->addActuals($assignmentId, 'approved', '200.00', null);

        $this->expectException(ValidationException::class);

        app(ActivityBalanceService::class)
            ->ensureWithinAvailable($assignmentId, 80001);
    }

    public function test_amount_is_rejected_when_allocation_is_missing(): void
    {
        $assignmentId = $this->createAssignment();

        $this->expectException(ValidationException::class);

        app(ActivityBalanceService::class)
            ->ensureWithinAvailable($assignmentId, 100);
    }
}