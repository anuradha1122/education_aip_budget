<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ActivityBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EstimateHoldApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_second_estimate_cannot_be_approved_when_balance_is_held(): void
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
            'code' => 'HOLD-APPROVAL',
            'name' => 'Hold Approval Office',
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => '101',
            'description' => 'Approval balance test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $assignment = DB::table('aip_activity_offices')->insertGetId([
            'aip_activity_id' => $activity,
            'office_id' => $office,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $fund = DB::table('funds')->where('code', 'PF')->value('id');

        if ($fund === null) {
            $fund = DB::table('funds')->insertGetId([
                'code' => 'PF',
                'name' => 'Provincial Fund',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $vote = DB::table('votes')->where('code', '001')->value('id');

        if ($vote === null) {
            $vote = DB::table('votes')->insertGetId([
                'code' => '001',
                'description' => 'Education',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('aip_activity_funding_entries')->insert([
            'aip_activity_id' => $activity,
            'fund_id' => $fund,
            'vote_id' => $vote,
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

        // Two submitted estimates of Rs. 60,000 each.
        $first = $this->createSubmittedEstimate($assignment, 'First');
        $second = $this->createSubmittedEstimate($assignment, 'Second');

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $this->actingAs($admin)
            ->post('/estimate-approvals/'.$first.'/decision', [
                'decision' => 'approve',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('estimates', [
            'id' => $first,
            'draft_status' => 'approved',
        ]);

        $balance = app(ActivityBalanceService::class)
            ->forAssignment($assignment);

        $this->assertSame(6000000, $balance['held_cents']);
        $this->assertSame(4000000, $balance['available_cents']);

        $this->post('/estimate-approvals/'.$second.'/decision', [
            'decision' => 'approve',
        ])->assertSessionHasErrors('decision');

        // The rejected estimate remains submitted.
        $this->assertDatabaseHas('estimates', [
            'id' => $second,
            'draft_status' => 'submitted',
        ]);

        // Only the first approval creates a workflow event.
        $this->assertDatabaseCount('estimate_workflow_events', 1);

        $this->assertDatabaseHas('estimate_workflow_events', [
            'estimate_id' => $first,
            'action' => 'approved',
        ]);

        $this->assertDatabaseMissing('estimate_workflow_events', [
            'estimate_id' => $second,
            'action' => 'approved',
        ]);

        $balanceAfterRejection = app(ActivityBalanceService::class)
            ->forAssignment($assignment);

        $this->assertSame(6000000, $balanceAfterRejection['held_cents']);
        $this->assertSame(
            4000000,
            $balanceAfterRejection['available_cents']
        );
    }

    private function createSubmittedEstimate(
        int $assignment,
        string $title
    ): int {
        return DB::table('estimates')->insertGetId([
            'title' => $title,
            'aip_activity_office_id' => $assignment,
            'draft_status' => 'submitted',
            'form_data' => json_encode([
                'fund' => 'PF — Provincial Fund',
                'vote' => '001 — Education',
                'total_in_cents' => '6000000',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}