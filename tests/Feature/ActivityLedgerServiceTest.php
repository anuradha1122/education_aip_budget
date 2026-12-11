<?php

namespace Tests\Feature;

use App\Services\ActivityLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ActivityLedgerServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_ledger_shows_holds_and_recorded_actuals(): void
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
            'code' => 'LEDGER',
            'name' => 'Ledger Test Office',
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => '101',
            'description' => 'Ledger test activity',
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

        $heldEstimate = $this->estimate(
            $assignment,
            'Held estimate',
            '3000000',
            'approved'
        );

        $actualEstimate = $this->estimate(
            $assignment,
            'Completed estimate',
            '2000000',
            'approved'
        );

        // This draft must not appear as an approved ledger entry.
        $this->estimate(
            $assignment,
            'Draft estimate',
            '500000',
            'draft'
        );

        DB::table('programme_actuals')->insert([
            'estimate_id' => $actualEstimate,
            'status' => 'approved',
            'expenditure_amount' => '14000.00',
            'stationery_amount' => '1000.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ledger = app(ActivityLedgerService::class)
            ->forAssignment($assignment);

        $this->assertSame(
            'LEDGER',
            $ledger['assignment']->office_code
        );

        $this->assertSame(
            '10000000',
            $ledger['balance']['allocation_cents']
        );

        $this->assertSame(
            '1500000',
            $ledger['balance']['expenditure_cents']
        );

        $this->assertSame(
            '3000000',
            $ledger['balance']['held_cents']
        );

        $this->assertSame(
            '5500000',
            $ledger['balance']['available_cents']
        );

        $this->assertCount(2, $ledger['estimates']);

        $this->assertSame(
            $heldEstimate,
            $ledger['estimates'][0]['id']
        );

        $this->assertSame(
            'held',
            $ledger['estimates'][0]['balance_status']
        );

        $this->assertSame(
            $actualEstimate,
            $ledger['estimates'][1]['id']
        );

        $this->assertSame(
            'actual_recorded',
            $ledger['estimates'][1]['balance_status']
        );
    }

    private function estimate(
        int $assignment,
        string $title,
        string $totalInCents,
        string $status
    ): int {
        return DB::table('estimates')->insertGetId([
            'title' => $title,
            'aip_activity_office_id' => $assignment,
            'draft_status' => $status,
            'form_data' => json_encode([
                'total_in_cents' => $totalInCents,
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}