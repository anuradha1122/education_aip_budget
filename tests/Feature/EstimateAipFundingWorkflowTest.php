<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EstimateAipFundingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_draft_uses_fund_and_vote_from_the_aip_activity(): void
    {
        [$user, $assignment] = $this->fixture(true);

        $this->actingAs($user)
            ->post('/estimates', [
                'aip_activity_office_id' => $assignment,
                'form' => $this->form(),
            ])
            ->assertSessionHasNoErrors();

        $estimate = DB::table('estimates')->first();

        $this->assertNotNull($estimate);

        $saved = json_decode(
            $estimate->form_data,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $this->assertSame('PF — Provincial Fund', $saved['fund']);
        $this->assertSame('001 — Education', $saved['vote']);

        $this->assertDatabaseCount('estimate_draft_events', 1);
    }

    public function test_different_fund_and_vote_are_rejected_without_saving(): void
    {
        [$user, $assignment] = $this->fixture(true);

        $form = $this->form();
        $form['fund'] = 'WB';
        $form['vote'] = '002';

        $this->actingAs($user)
            ->post('/estimates', [
                'aip_activity_office_id' => $assignment,
                'form' => $form,
            ])
            ->assertSessionHasErrors(['form.fund', 'form.vote']);

        $this->assertDatabaseCount('estimates', 0);
        $this->assertDatabaseCount('estimate_draft_events', 0);
    }

    public function test_missing_aip_funding_blocks_draft_creation(): void
    {
        [$user, $assignment] = $this->fixture(false);

        $this->actingAs($user)
            ->post('/estimates', [
                'aip_activity_office_id' => $assignment,
                'form' => $this->form(),
            ])
            ->assertSessionHasErrors('aip_activity_office_id');

        $this->assertDatabaseCount('estimates', 0);
        $this->assertDatabaseCount('estimate_draft_events', 0);
    }

    public function test_approval_rejects_an_estimate_if_aip_fund_changes(): void
    {
        [$director, $assignment] = $this->fixture(true);

        $this->actingAs($director)
            ->post('/estimates', [
                'aip_activity_office_id' => $assignment,
                'form' => $this->form(),
            ])
            ->assertSessionHasNoErrors();

        $estimateId = DB::table('estimates')->value('id');

        $this->assertNotNull($estimateId);

        // Prepare a submitted estimate to test the approval transition.
        DB::table('estimates')
            ->where('id', $estimateId)
            ->update(['draft_status' => 'submitted']);

        $newFund = DB::table('funds')->insertGetId([
            'code' => 'WB',
            'name' => 'World Bank',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activityId = DB::table('aip_activity_offices')
            ->where('id', $assignment)
            ->value('aip_activity_id');

        DB::table('aip_activity_funding_entries')
            ->where('aip_activity_id', $activityId)
            ->update([
                'fund_id' => $newFund,
                'updated_at' => now(),
            ]);

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $this->actingAs($admin)
            ->post('/estimate-approvals/'.$estimateId.'/decision', [
                'decision' => 'approve',
            ])
            ->assertSessionHasErrors('decision');

        $this->assertDatabaseHas('estimates', [
            'id' => $estimateId,
            'draft_status' => 'submitted',
        ]);

        $this->assertDatabaseMissing('estimate_workflow_events', [
            'estimate_id' => $estimateId,
            'action' => 'approved',
        ]);
    }

    public function test_approval_rejects_an_estimate_if_aip_vote_changes(): void
    {
        [$director, $assignment] = $this->fixture(true);

        $this->actingAs($director)
            ->post('/estimates', [
                'aip_activity_office_id' => $assignment,
                'form' => $this->form(),
            ])
            ->assertSessionHasNoErrors();

        $estimateId = DB::table('estimates')->value('id');

        $this->assertNotNull($estimateId);

        DB::table('estimates')
            ->where('id', $estimateId)
            ->update(['draft_status' => 'submitted']);

        $newVote = DB::table('votes')->insertGetId([
            'code' => '002',
            'description' => 'Other vote',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activityId = DB::table('aip_activity_offices')
            ->where('id', $assignment)
            ->value('aip_activity_id');

        DB::table('aip_activity_funding_entries')
            ->where('aip_activity_id', $activityId)
            ->update([
                'vote_id' => $newVote,
                'updated_at' => now(),
            ]);

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $this->actingAs($admin)
            ->post('/estimate-approvals/'.$estimateId.'/decision', [
                'decision' => 'approve',
            ])
            ->assertSessionHasErrors('decision');

        $this->assertDatabaseHas('estimates', [
            'id' => $estimateId,
            'draft_status' => 'submitted',
        ]);

        $this->assertDatabaseMissing('estimate_workflow_events', [
            'estimate_id' => $estimateId,
            'action' => 'approved',
        ]);
    }

    public function test_draft_edit_rejects_different_fund_and_vote(): void
    {
        [$director, $assignment] = $this->fixture(true);

        $this->actingAs($director)
            ->post('/estimates', [
                'aip_activity_office_id' => $assignment,
                'form' => $this->form(),
            ])
            ->assertSessionHasNoErrors();

        $estimate = DB::table('estimates')->first();

        $this->assertNotNull($estimate);

        $originalForm = $estimate->form_data;
        $changed = $this->form();
        $changed['title'] = 'Changed title';
        $changed['fund'] = 'WB';
        $changed['vote'] = '002';

        $this->put('/estimates/'.$estimate->id, [
            'form' => $changed,
        ])->assertSessionHasErrors(['form.fund', 'form.vote']);

        $this->assertSame(
            $originalForm,
            DB::table('estimates')
                ->where('id', $estimate->id)
                ->value('form_data')
        );

        $this->assertDatabaseHas('estimates', [
            'id' => $estimate->id,
            'title' => 'Test programme',
            'draft_status' => 'draft',
        ]);

        $this->assertDatabaseCount('estimate_draft_events', 1);
    }

    public function test_legacy_request_cannot_create_an_estimate_without_fund_and_vote(): void
    {
        [, $assignment] = $this->fixture(true);

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $this->actingAs($admin)
            ->post('/estimates', [
                'aip_activity_office_id' => $assignment,
                'title' => 'Legacy estimate',
                'items' => [[
                    'description' => 'Item',
                    'rate_in_cents' => 10000,
                    'units' => 1,
                    'people' => 1,
                ]],
            ])
            ->assertSessionHasErrors('form');

        $this->assertDatabaseCount('estimates', 0);
        $this->assertDatabaseCount('estimate_items', 0);
    }

    private function form(): array
    {
        return [
            'title' => 'Test programme',
            'fund' => '',
            'vote' => '',
            'sections' => [[
                'title' => 'Expenses',
                'rows' => [[
                    'description' => 'Lecture',
                    'mode' => 'manual',
                    'rate' => '',
                    'quantity' => '',
                    'people' => '',
                    'manual' => '100.00',
                ]],
            ]],
        ];
    }

    private function fixture(bool $withFunding): array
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

        $designation = DB::table('designations')->insertGetId([
            'code' => 'DIR',
            'name' => 'Director',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $officer = DB::table('officers')->insertGetId([
            'office_id' => $office,
            'designation_id' => $designation,
            'name' => 'Test officer',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $user->id,
            'role' => 'subject_director',
            'office_id' => $office,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('user_officer_links')->insert([
            'user_id' => $user->id,
            'officer_id' => $officer,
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
            'officer_id' => $officer,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('aip_allocations')->insert([
            'aip_activity_office_id' => $assignment,
            'amount' => '10000.00',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($withFunding) {
            $fund = DB::table('funds')->insertGetId([
                'code' => 'PF',
                'name' => 'Provincial Fund',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $vote = DB::table('votes')->insertGetId([
                'code' => '001',
                'description' => 'Education',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('aip_activity_funding_entries')->insert([
                'aip_activity_id' => $activity,
                'fund_id' => $fund,
                'vote_id' => $vote,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return [$user, $assignment];
    }
}