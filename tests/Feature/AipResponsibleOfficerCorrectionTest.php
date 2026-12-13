<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AipResponsibleOfficerCorrectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_officer_change_invalidates_drafts_but_preserves_submitted_and_approved(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $year = DB::table('financial_years')->insertGetId([
            'year' => 2032,
            'start_date' => '2032-01-01',
            'end_date' => '2032-12-31',
            'is_closed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $office = DB::table('offices')->insertGetId([
            'code' => 'CHANGE',
            'name' => 'Office',
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $designation = DB::table('designations')->insertGetId([
            'code' => 'CHANGE',
            'name' => 'Director',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $old = DB::table('officers')->insertGetId([
            'office_id' => $office,
            'designation_id' => $designation,
            'name' => 'Old',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $new = DB::table('officers')->insertGetId([
            'office_id' => $office,
            'designation_id' => $designation,
            'name' => 'New',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $subject = DB::table('subjects')->insertGetId([
            'office_id' => $office,
            'code' => 'CHANGE',
            'name' => 'Subject',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([$old, $new] as $officer) {
            DB::table('officer_subject_assignments')->insert([
                'officer_id' => $officer,
                'subject_id' => $subject,
                'active_marker' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $creator = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $creator->id,
            'role' => 'subject_director',
            'office_id' => $office,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('user_officer_links')->insert([
            'user_id' => $creator->id,
            'officer_id' => $old,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => '001',
            'description' => 'Activity',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $link = DB::table('aip_activity_offices')->insertGetId([
            'aip_activity_id' => $activity,
            'office_id' => $office,
            'subject_id' => $subject,
            'officer_id' => $old,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('aip_allocations')->insert([
            'aip_activity_office_id' => $link,
            'amount' => '100000.00',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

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

        // This test focuses on officer correction, so the existing
        // estimates use a valid zero-value total.
        $savedForm = json_encode([
            'fund' => 'PF — Provincial Fund',
            'vote' => '001 — Education',
            'total_in_cents' => '0',
        ], JSON_THROW_ON_ERROR);

        $ids = [];

        foreach (['draft', 'submitted', 'approved'] as $status) {
            $ids[$status] = DB::table('estimates')->insertGetId([
                'title' => $status,
                'created_by' => $creator->id,
                'aip_activity_office_id' => $link,
                'draft_status' => $status,
                'form_data' => $savedForm,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $url = '/aip-activity-offices/'.$link.'/correct-officer';

        $payload = [
            'officer_id' => $new,
            'subject_id' => $subject,
            'original_officer_id' => $old,
            'original_subject_id' => $subject,
        ];

        $this->actingAs($admin)
            ->put($url, $payload)
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('aip_activity_offices', [
            'id' => $link,
            'officer_id' => $new,
        ]);

        $this->assertDatabaseHas('estimates', [
            'id' => $ids['draft'],
            'draft_status' => 'invalid',
        ]);

        foreach (['submitted', 'approved'] as $status) {
            $this->assertDatabaseHas('estimates', [
                'id' => $ids[$status],
                'draft_status' => $status,
            ]);
        }

        $this->assertDatabaseHas('estimate_workflow_events', [
            'estimate_id' => $ids['draft'],
            'action' => 'invalidated',
            'actor_id' => $admin->id,
        ]);

        $this->assertDatabaseHas('aip_activity_office_audit_events', [
            'aip_activity_office_id' => $link,
            'action' => 'corrected',
            'actor_id' => $admin->id,
        ]);

        $this->put($url, $payload)
            ->assertSessionHasErrors('officer_id');

        $this->actingAs($creator)
            ->get('/estimates/'.$ids['submitted'])
            ->assertOk();

        $this->get('/estimates/'.$ids['approved'])
            ->assertOk();

        $this->get('/estimates/'.$ids['draft'])
            ->assertOk();

        $this->get('/estimates/'.$ids['draft'].'/edit')
            ->assertForbidden();

        $this->get('/estimates/'.$ids['draft'].'/print')
            ->assertForbidden();

        $this->post('/estimates/'.$ids['draft'].'/submit')
            ->assertForbidden();

        // A returned estimate remains available to its original creator.
        $this->actingAs($admin)
            ->post(
                '/estimate-approvals/'.$ids['submitted'].'/decision',
                [
                    'decision' => 'return',
                    'reason' => 'Please correct',
                ]
            )
            ->assertSessionHasNoErrors();

        $this->actingAs($creator)
            ->get('/estimates')
            ->assertOk();

        $this->get('/estimates/'.$ids['submitted'].'/edit')
            ->assertOk();

        $form = [
            'title' => 'Corrected',
            'fund' => null,
            'sections' => [[
                'title' => 'Expenses',
                'rows' => [[
                    'description' => 'Lecture',
                    'mode' => 'calculated',
                    'rate' => '100',
                    'quantity' => '1',
                    'people' => '1',
                    'manual' => null,
                ]],
            ]],
        ];

        $this->put('/estimates/'.$ids['submitted'], [
            'form' => $form,
        ])->assertSessionHasNoErrors();

        $this->post('/estimates/'.$ids['submitted'].'/submit')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('estimates', [
            'id' => $ids['submitted'],
            'draft_status' => 'submitted',
            'title' => 'Corrected',
        ]);

        $this->get('/estimates/'.$ids['draft'].'/edit')
            ->assertForbidden();

        $this->actingAs(User::factory()->create())
            ->put($url, $payload)
            ->assertForbidden();
    }
}