<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EstimateApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function director(string $code): array
    {
        $year = DB::table('financial_years')->where('year', 2027)->value('id') ?? DB::table('financial_years')->insertGetId(['year' => 2027, 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'is_closed' => false, 'created_at' => now(), 'updated_at' => now()]);
        $office = DB::table('offices')->insertGetId(['code' => $code, 'name' => $code, 'type' => 'zonal', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $designation = DB::table('designations')->insertGetId(['code' => $code, 'name' => 'Director', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $officer = DB::table('officers')->insertGetId(['office_id' => $office, 'designation_id' => $designation, 'name' => $code, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $user = User::factory()->create();
        DB::table('user_access_assignments')->insert(['user_id' => $user->id, 'role' => 'subject_director', 'office_id' => $office, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_officer_links')->insert(['user_id' => $user->id, 'officer_id' => $officer, 'created_at' => now(), 'updated_at' => now()]);
        $activity = DB::table('aip_activities')->insertGetId(['financial_year_id' => $year, 'activity_number' => $code, 'description' => 'Activity', 'created_at' => now(), 'updated_at' => now()]);
        $link = DB::table('aip_activity_offices')->insertGetId(['aip_activity_id' => $activity, 'office_id' => $office, 'officer_id' => $officer, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('aip_allocations')->insert([
                    'aip_activity_office_id' => $link,
                    'amount' => '100000.00',
                    'revision' => 1,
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
        return [$user, $link, $year];
    }

    private function form(): array
    {
        return ['title' => 'Draft', 'fund' => null, 'sections' => [['title' => 'Expenses', 'rows' => [
            ['description' => 'Lecture', 'mode' => 'calculated', 'rate' => '1200.50', 'quantity' => '4.50', 'people' => '2', 'manual' => null],
            ['description' => 'Other', 'mode' => 'manual', 'rate' => null, 'quantity' => null, 'people' => null, 'manual' => '10.25'],
        ]]]];
    }

    public function test_submission_return_and_approval_are_scoped_and_audited(): void
    {
        [$owner, $link] = $this->director('ZONE-A');
        [$other, $otherLink] = $this->director('ZONE-B');
        $officeA = DB::table('aip_activity_offices')->where('id', $link)->value('office_id');
        $admin = User::factory()->create();
        DB::table('user_access_assignments')->insert(['user_id' => $admin->id, 'role' => 'zonal_admin', 'office_id' => $officeA, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($owner)->post('/estimates', ['aip_activity_office_id' => $link, 'form' => $this->form()])->assertSessionHasNoErrors();
        $id = DB::table('estimates')->value('id');
        $this->actingAs($other)->post('/estimates/'.$id.'/submit')->assertForbidden();
        $this->actingAs($owner)->post('/estimates/'.$id.'/submit')->assertSessionHasNoErrors();
        $this->get('/estimates/'.$id.'/edit')->assertForbidden();
        $this->assertDatabaseHas('estimates', ['id' => $id, 'draft_status' => 'submitted']);
        $this->actingAs($admin)->get('/estimate-approvals/'.$id)->assertOk();
        $this->post('/estimate-approvals/'.$id.'/decision', ['decision' => 'return'])->assertSessionHasErrors('reason');
        $this->post('/estimate-approvals/'.$id.'/decision', ['decision' => 'return', 'reason' => 'Please correct the amount'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('estimates', ['id' => $id, 'draft_status' => 'draft']);
        $this->actingAs($owner)->get('/estimates/'.$id.'/edit')->assertOk();
        $this->post('/estimates/'.$id.'/submit')->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/estimate-approvals/'.$id.'/decision', ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('estimates', ['id' => $id, 'draft_status' => 'approved']);
        $this->assertDatabaseHas('estimate_workflow_events', ['estimate_id' => $id, 'actor_id' => $admin->id, 'action' => 'returned', 'reason' => 'Please correct the amount']);
        $this->assertDatabaseHas('estimate_workflow_events', ['estimate_id' => $id, 'actor_id' => $admin->id, 'action' => 'approved']);
        $this->post('/estimate-approvals/'.$id.'/decision', ['decision' => 'approve'])->assertSessionHasErrors('decision');
        $this->actingAs($owner)->get('/estimates/'.$id.'/edit')->assertForbidden();
        $this->actingAs($other)->post('/estimates', ['aip_activity_office_id' => $otherLink, 'form' => $this->form()])->assertSessionHasNoErrors();
        $otherId = DB::table('estimates')->where('created_by', $other->id)->value('id');
        $this->post('/estimates/'.$otherId.'/submit')->assertSessionHasNoErrors();
        $this->actingAs($admin)->get('/estimate-approvals/'.$otherId)->assertForbidden();
        $this->post('/estimate-approvals/'.$otherId.'/decision', ['decision' => 'approve'])->assertForbidden();
    }

    public function test_closed_year_cannot_be_approved(): void
    {
        [$owner, $link, $year] = $this->director('ZONE-A');
        $this->actingAs($owner)->post('/estimates', ['aip_activity_office_id' => $link, 'form' => $this->form()])->assertSessionHasNoErrors();
        $id = DB::table('estimates')->value('id');
        $this->post('/estimates/'.$id.'/submit')->assertSessionHasNoErrors();
        DB::table('financial_years')->where('id', $year)->update(['is_closed' => true]);
        $admin = User::factory()->create(); $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin)->post('/estimate-approvals/'.$id.'/decision', ['decision' => 'approve'])->assertSessionHasErrors('decision');
        $this->assertDatabaseHas('estimates', ['id' => $id, 'draft_status' => 'submitted']);
    }
}
