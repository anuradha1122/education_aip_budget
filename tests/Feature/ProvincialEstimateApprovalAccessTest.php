<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProvincialEstimateApprovalAccessTest extends TestCase
{
    use RefreshDatabase;

    private function createSubmittedEstimate(
        int $year,
        string $officeCode,
        string $officeType,
        string $activityNumber
    ): int {
        $office = DB::table('offices')->insertGetId([
            'code' => $officeCode,
            'name' => $officeCode,
            'type' => $officeType,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => $activityNumber,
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

        return DB::table('estimates')->insertGetId([
            'title' => 'Estimate '.$officeCode,
            'aip_activity_office_id' => $assignment,
            'draft_status' => 'submitted',
            'form_data' => json_encode([
                'fund' => 'PF — Provincial Fund',
                'vote' => '001 — Education',
                'total_in_cents' => '3000000',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_provincial_admin_can_approve_only_provincial_office_estimates(): void
    {
        $year = DB::table('financial_years')->insertGetId([
            'year' => 2027,
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'is_closed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $provincialEstimate = $this->createSubmittedEstimate(
            $year,
            'PDE',
            'provincial',
            '101'
        );

        $zonalEstimate = $this->createSubmittedEstimate(
            $year,
            'ZONE-A',
            'zonal',
            '102'
        );

        $provincialAdmin = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $provincialAdmin->id,
            'role' => 'provincial_admin',
            'office_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($provincialAdmin)
            ->get('/estimate-approvals')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('estimate-approvals/index')
                ->has('estimates.data', 1)
                ->where(
                    'estimates.data.0.id',
                    $provincialEstimate
                )
            );

        $this->get('/estimate-approvals/'.$provincialEstimate)
            ->assertOk();

        $this->get('/estimate-approvals/'.$zonalEstimate)
            ->assertForbidden();

        $this->post(
            '/estimate-approvals/'.$zonalEstimate.'/decision',
            ['decision' => 'approve']
        )->assertForbidden();

        $this->assertDatabaseHas('estimates', [
            'id' => $zonalEstimate,
            'draft_status' => 'submitted',
        ]);

        $this->assertDatabaseMissing('estimate_workflow_events', [
            'estimate_id' => $zonalEstimate,
            'action' => 'approved',
        ]);

        $this->post(
            '/estimate-approvals/'.$provincialEstimate.'/decision',
            ['decision' => 'approve']
        )->assertSessionHasNoErrors();

        $this->assertDatabaseHas('estimates', [
            'id' => $provincialEstimate,
            'draft_status' => 'approved',
        ]);

        $this->assertDatabaseHas('estimate_workflow_events', [
            'estimate_id' => $provincialEstimate,
            'actor_id' => $provincialAdmin->id,
            'action' => 'approved',
        ]);

        // System administrator still sees estimates across offices.
        $systemAdmin = User::factory()->create();
        $systemAdmin->forceFill(['is_admin' => true])->save();

        $this->actingAs($systemAdmin)
            ->get('/estimate-approvals')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('estimates.data', 2)
            );

        $this->get('/estimate-approvals/'.$zonalEstimate)
            ->assertOk();
    }
}