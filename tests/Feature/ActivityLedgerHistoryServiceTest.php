<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ActivityLedgerHistoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ActivityLedgerHistoryServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_contains_allocation_and_saved_actual_changes(): void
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
            'code' => 'HISTORY',
            'name' => 'History Office',
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => '101',
            'description' => 'History test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $assignment = DB::table('aip_activity_offices')->insertGetId([
            'aip_activity_id' => $activity,
            'office_id' => $office,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $actor = User::factory()->create([
            'name' => 'History Tester',
        ]);

        DB::table('aip_allocation_events')->insert([
            'aip_activity_office_id' => $assignment,
            'actor_id' => $actor->id,
            'old_amount' => '50000.00',
            'new_amount' => '100000.00',
            'reason' => 'Allocation increased',
            'revision' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $estimate = DB::table('estimates')->insertGetId([
            'title' => 'Approved estimate',
            'aip_activity_office_id' => $assignment,
            'draft_status' => 'approved',
            'form_data' => json_encode([
                'total_in_cents' => '3000000',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $actual = DB::table('programme_actuals')->insertGetId([
            'estimate_id' => $estimate,
            'status' => 'approved',
            'expenditure_amount' => '25000.00',
            'stationery_amount' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('programme_actual_events')->insert([
            'programme_actual_id' => $actual,
            'actor_id' => $actor->id,
            'action' => 'updated',
            'old_values' => json_encode([
                'expenditure_amount' => '20000.00',
            ], JSON_THROW_ON_ERROR),
            'new_values' => json_encode([
                'expenditure_amount' => '25000.00',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $history = app(ActivityLedgerHistoryService::class)
            ->forAssignment($assignment);

        $this->assertCount(1, $history['allocation_history']);
        $this->assertSame(
            2,
            $history['allocation_history'][0]['revision']
        );
        $this->assertSame(
            'Allocation increased',
            $history['allocation_history'][0]['reason']
        );
        $this->assertSame(
            'History Tester',
            $history['allocation_history'][0]['actor_name']
        );

        $this->assertCount(1, $history['actual_history']);
        $this->assertSame(
            $estimate,
            $history['actual_history'][0]['estimate_id']
        );
        $this->assertSame(
            'updated',
            $history['actual_history'][0]['action']
        );
        $this->assertSame(
            '20000.00',
            $history['actual_history'][0]['old_values']['expenditure_amount']
        );
        $this->assertSame(
            '25000.00',
            $history['actual_history'][0]['new_values']['expenditure_amount']
        );
        $this->assertSame(
            'History Tester',
            $history['actual_history'][0]['actor_name']
        );
    }
}