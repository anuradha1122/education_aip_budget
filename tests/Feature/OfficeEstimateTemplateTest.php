<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OfficeEstimateTemplateTest extends TestCase
{
    use RefreshDatabase;

    private function office(
        string $code,
        string $type = 'zonal'
    ): int {
        return DB::table('offices')->insertGetId([
            'code' => $code,
            'name' => $code,
            'type' => $type,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function scopedUser(int $office, string $role): User
    {
        $user = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $user->id,
            'role' => $role,
            'office_id' => $role === 'provincial_admin'
                ? null
                : $office,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($role === 'subject_director') {
            $designation = DB::table('designations')->insertGetId([
                'code' => 'D'.$office,
                'name' => 'Director',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $officer = DB::table('officers')->insertGetId([
                'office_id' => $office,
                'designation_id' => $designation,
                'name' => 'Director',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('user_officer_links')->insert([
                'user_id' => $user->id,
                'officer_id' => $officer,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $user;
    }

    private function input(int $revision = 0): array
    {
        return [
            'revision' => $revision,
            'template' => [
                'circular_number' => 'C1',
                'circular_paragraph' => 'Circular',
                'sections' => [[
                    'title' => 'Section',
                    'rows' => [[
                        'description' => 'Full description',
                        'mode' => 'calculated',
                        'rate' => '500',
                        'quantity' => '',
                        'people' => '',
                        'manual' => '',
                    ]],
                ]],
            ],
        ];
    }

    public function test_office_roles_cannot_modify_another_office_and_updates_are_audited(): void
    {
        $one = $this->office('ONE');
        $two = $this->office('TWO');

        $director = $this->scopedUser($one, 'subject_director');

        $this->actingAs($director)
            ->get('/estimate-templates?office='.$one)
            ->assertOk();

        $this->get('/estimate-templates?office='.$two)
            ->assertForbidden();

        $this->put('/estimate-templates/'.$two, $this->input())
            ->assertForbidden();

        $this->put('/estimate-templates/'.$one, $this->input())
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('office_estimate_templates', [
            'office_id' => $one,
            'revision' => 1,
        ]);

        $this->assertDatabaseHas('office_estimate_template_events', [
            'office_id' => $one,
            'actor_id' => $director->id,
            'revision' => 1,
        ]);

        $this->put('/estimate-templates/'.$one, $this->input())
            ->assertSessionHasErrors('revision');

        $this->assertDatabaseCount(
            'office_estimate_template_events',
            1
        );

        $this->actingAs($this->scopedUser($two, 'zonal_admin'))
            ->put('/estimate-templates/'.$one, $this->input(1))
            ->assertForbidden();
    }

    public function test_provincial_admin_is_limited_to_provincial_office_templates(): void
    {
        $province = $this->office('PDE', 'provincial');
        $zone = $this->office('ZONE-A', 'zonal');

        $provincialAdmin = $this->scopedUser(
            $province,
            'provincial_admin'
        );

        $this->actingAs($provincialAdmin)
            ->get('/estimate-templates')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('estimate-templates/index')
                ->has('offices', 1)
                ->where('offices.0.id', $province)
            );

        $this->get('/estimate-templates?office='.$zone)
            ->assertForbidden();

        $this->put('/estimate-templates/'.$zone, $this->input())
            ->assertForbidden();

        $this->assertDatabaseMissing('office_estimate_templates', [
            'office_id' => $zone,
        ]);

        $this->put(
            '/estimate-templates/'.$province,
            $this->input()
        )->assertSessionHasNoErrors();

        $this->assertDatabaseHas('office_estimate_templates', [
            'office_id' => $province,
            'revision' => 1,
        ]);

        $this->assertDatabaseHas('office_estimate_template_events', [
            'office_id' => $province,
            'actor_id' => $provincialAdmin->id,
            'revision' => 1,
        ]);

        // The system administrator can still manage a zonal template.
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $this->actingAs($admin)
            ->put('/estimate-templates/'.$zone, $this->input())
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('office_estimate_templates', [
            'office_id' => $zone,
            'revision' => 1,
        ]);

        $this->actingAs(User::factory()->create())
            ->get('/estimate-templates')
            ->assertForbidden();

        $this->put('/estimate-templates/'.$province, $this->input(1))
            ->assertForbidden();

        $this->assertDatabaseCount('office_estimate_templates', 2);
    }

    public function test_new_estimate_receives_only_its_office_template_and_saved_draft_keeps_its_snapshot(): void
    {
        $one = $this->office('ONE');
        $two = $this->office('TWO');

        $directorOne = $this->scopedUser(
            $one,
            'subject_director'
        );

        $directorTwo = $this->scopedUser(
            $two,
            'subject_director'
        );

        $inputOne = $this->input();
        $inputOne['template']['circular_number'] = 'CIRC-ONE';
        $inputOne['template']['sections'][0]['rows'][0]['rate'] = '500';

        $inputTwo = $this->input();
        $inputTwo['template']['circular_number'] = 'CIRC-TWO';
        $inputTwo['template']['sections'][0]['rows'][0]['rate'] = '900';

        $this->actingAs($directorOne)
            ->put('/estimate-templates/'.$one, $inputOne)
            ->assertSessionHasNoErrors();

        $this->actingAs($directorTwo)
            ->put('/estimate-templates/'.$two, $inputTwo)
            ->assertSessionHasNoErrors();

        $year = DB::table('financial_years')->insertGetId([
            'year' => 2027,
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'is_closed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => '100',
            'description' => 'Activity',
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

        $officerOne = DB::table('user_officer_links')
            ->where('user_id', $directorOne->id)
            ->value('officer_id');

        $officerTwo = DB::table('user_officer_links')
            ->where('user_id', $directorTwo->id)
            ->value('officer_id');

        $linkOne = DB::table('aip_activity_offices')->insertGetId([
            'aip_activity_id' => $activity,
            'office_id' => $one,
            'officer_id' => $officerOne,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('aip_allocations')->insert([
            'aip_activity_office_id' => $linkOne,
            'amount' => '100000.00',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('aip_activity_offices')->insert([
            'aip_activity_id' => $activity,
            'office_id' => $two,
            'officer_id' => $officerTwo,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($directorOne)
            ->get('/estimates/create')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('assignments', 1)
                ->where('assignments.0.id', $linkOne)
                ->where(
                    'officeTemplates.'.$one.'.circular_number',
                    'CIRC-ONE'
                )
                ->where(
                    'officeTemplates.'.$one.'.sections.0.rows.0.rate',
                    '500'
                )
                ->missing('officeTemplates.'.$two)
            );

        $savedTemplate = json_decode(
            DB::table('office_estimate_templates')
                ->where('office_id', $one)
                ->value('template_data'),
            true
        );

        $form = $savedTemplate;
        $form['title'] = 'Saved draft';

        $this->post('/estimates', [
            'aip_activity_office_id' => $linkOne,
            'form' => $form,
        ])->assertSessionHasNoErrors();

        $estimateId = DB::table('estimates')->value('id');

        $before = DB::table('estimates')
            ->where('id', $estimateId)
            ->value('form_data');

        $revised = $this->input(1);
        $revised['template']['circular_number'] = 'CIRC-UPDATED';
        $revised['template']['sections'][0]['rows'][0]['rate'] = '750';

        $this->put('/estimate-templates/'.$one, $revised)
            ->assertSessionHasNoErrors();

        $this->assertSame(
            $before,
            DB::table('estimates')
                ->where('id', $estimateId)
                ->value('form_data')
        );

        $this->get('/estimates/create')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where(
                    'officeTemplates.'.$one.'.circular_number',
                    'CIRC-UPDATED'
                )
                ->where(
                    'officeTemplates.'.$one.'.sections.0.rows.0.rate',
                    '750'
                )
                ->missing('officeTemplates.'.$two)
            );

        $this->actingAs($directorTwo)
            ->get('/estimates/create')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where(
                    'officeTemplates.'.$two.'.circular_number',
                    'CIRC-TWO'
                )
                ->missing('officeTemplates.'.$one)
            );
    }
}