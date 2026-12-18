<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EstimateDraftWorkflowTest extends TestCase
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

    public function test_reporting_fields_are_saved_and_reopened_with_the_draft(): void
    {
        [$user, $link] = $this->director('ZONE-REPORT');

        $form = $this->form();

        $form['programme_start_date'] = '2027-03-01';
        $form['programme_end_date'] = '2027-03-03';
        $form['planned_participants'] = [
            'teachers' => '25',
            'students' => '0',
            'isas' => null,
        ];

        $this->actingAs($user)
            ->post('/estimates', [
                'aip_activity_office_id' => $link,
                'form' => $form,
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

        $this->assertSame('2027-03-01', $saved['programme_start_date']);
        $this->assertSame('2027-03-03', $saved['programme_end_date']);
        $this->assertSame('25', (string) $saved['planned_participants']['teachers']);
        $this->assertSame('0', (string) $saved['planned_participants']['students']);
        $this->assertNull($saved['planned_participants']['isas']);

        $this->get('/estimates/'.$estimate->id.'/edit')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('estimates/create')
                ->where('editEstimate.form.programme_start_date', '2027-03-01')
                ->where('editEstimate.form.programme_end_date', '2027-03-03')
                ->where('editEstimate.form.planned_participants.teachers', '25')
                ->where('editEstimate.form.planned_participants.students', '0')
                ->where('editEstimate.form.planned_participants.isas', null)
            );

        $form['programme_end_date'] = '2027-03-04';
        $form['planned_participants']['teachers'] = '30';

        $this->put('/estimates/'.$estimate->id, ['form' => $form])
            ->assertSessionHasNoErrors();

        $updated = json_decode(
            DB::table('estimates')
                ->where('id', $estimate->id)
                ->value('form_data'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $this->assertSame('2027-03-04', $updated['programme_end_date']);
        $this->assertSame('30', (string) $updated['planned_participants']['teachers']);
        $this->assertSame('0', (string) $updated['planned_participants']['students']);
    }

    private function form(): array
    {
        return ['title' => 'Draft', 'fund' => null, 'sections' => [['title' => 'Expenses', 'rows' => [
            ['description' => 'Lecture', 'mode' => 'calculated', 'rate' => '1200.50', 'quantity' => '4.50', 'people' => '2', 'manual' => null],
            ['description' => 'Other', 'mode' => 'manual', 'rate' => null, 'quantity' => null, 'people' => null, 'manual' => '10.25'],
        ]]]];
    }

    public function test_owner_can_save_and_edit_a_calculated_draft_with_history(): void
    {
        [$user, $link] = $this->director('ZONE-A');
        $this->actingAs($user)->get('/estimates/create')->assertOk()->assertInertia(fn ($p) => $p->has('assignments', 1)->where('defaultOfficeName', 'ZONE-A')->has('fundOptions')->has('voteOptions'));
        $this->post('/estimates', ['aip_activity_office_id' => $link, 'form' => $this->form()])->assertSessionHasNoErrors();
        $estimate = DB::table('estimates')->first();
        $this->assertSame('2027/ZONE-A/EST/0001', $estimate->reference);
        $form = json_decode($estimate->form_data, true);
        $this->assertSame('1081475', $form['total_in_cents']);
        $this->assertSame('PF — Provincial Fund', $form['fund']);
        $this->assertSame('001 — Education', $form['vote']);
        $this->assertSame('', $form['sections'][0]['rows'][0]['manual']);
        $this->get('/estimates/'.$estimate->id.'/edit')->assertOk();
        $changed = $this->form(); $changed['title'] = 'Updated draft';
        $this->put('/estimates/'.$estimate->id, ['form' => $changed])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('estimates', ['id' => $estimate->id, 'title' => 'Updated draft', 'reference' => $estimate->reference]);
        $this->assertDatabaseCount('estimate_draft_events', 2);
    }

    public function test_directors_are_restricted_to_their_own_assignment_and_draft(): void
    {
        [$owner, $link] = $this->director('ZONE-A');
        [$other, $otherLink] = $this->director('ZONE-B');
        $this->actingAs($owner)->post('/estimates', ['aip_activity_office_id' => $otherLink, 'form' => $this->form()])->assertForbidden();
        $this->post('/estimates', ['aip_activity_office_id' => $link, 'form' => $this->form()])->assertSessionHasNoErrors();
        $id = DB::table('estimates')->value('id');
        $this->actingAs($other)->get('/estimates/'.$id)->assertForbidden();
        $this->put('/estimates/'.$id, ['form' => $this->form()])->assertForbidden();
        $this->assertDatabaseCount('estimate_draft_events', 1);
    }

    public function test_example_rate_without_quantities_is_not_an_incomplete_line(): void
    {
        $form = $this->form();
        $form['sections'][0]['rows'] = [['description' => 'Example', 'mode' => 'calculated', 'rate' => '500', 'quantity' => '', 'people' => '', 'manual' => '']];
        $form['cash_expense'] = '10.25';
        $prepared = app(\App\Services\EstimateDraftService::class)->prepare($form);
        $this->assertFalse($prepared['incomplete']);
        $this->assertSame('0', $prepared['total_in_cents']);
        $this->assertSame('10.25', $prepared['cash_expense']);
    }

    public function test_closed_year_blocks_new_and_updated_drafts(): void
    {
        [$user, $link, $year] = $this->director('ZONE-A');
        $this->actingAs($user)->post('/estimates', ['aip_activity_office_id' => $link, 'form' => $this->form()])->assertSessionHasNoErrors();
        $id = DB::table('estimates')->value('id');
        DB::table('financial_years')->where('id', $year)->update(['is_closed' => true]);
        $this->get('/estimates/'.$id.'/edit')->assertForbidden();
        $this->put('/estimates/'.$id, ['form' => $this->form()])->assertSessionHasErrors('form');
        $this->post('/estimates', ['aip_activity_office_id' => $link, 'form' => $this->form()])->assertSessionHasErrors('aip_activity_office_id');
        $this->assertDatabaseCount('estimates', 1);
    }
    public function test_print_view_is_scoped_and_uses_saved_multilingual_draft_values(): void
    {
        [$owner, $link] = $this->director('ZONE-A');
        [$other] = $this->director('ZONE-B');
        $form = $this->form();
        $form['title'] = 'වැඩසටහන / நிகழ்ச்சி / Programme';
        $form['sections'][0]['rows'][0]['description'] = 'දේශන / விரிவுரை / Lecture';
        $this->actingAs($owner)->post('/estimates', ['aip_activity_office_id' => $link, 'form' => $form])->assertSessionHasNoErrors();
        $estimate = DB::table('estimates')->first();
        $this->get('/estimates/'.$estimate->id.'/print')->assertOk()->assertInertia(fn ($p) => $p
            ->component('estimates/print')->where('estimate.reference', $estimate->reference)->where('estimate.activity_number', 'ZONE-A')
            ->where('form.title', 'වැඩසටහන / நிகழ்ச்சி / Programme')
            ->where('form.sections.0.rows.0.description', 'දේශන / விரிவுரை / Lecture')
            ->where('form.total_in_cents', '1081475'));
        $this->actingAs($other)->get('/estimates/'.$estimate->id.'/print')->assertForbidden();
        $admin = User::factory()->create(); $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin)->get('/estimates/'.$estimate->id.'/print')->assertOk();
        auth()->logout();
        $this->get('/estimates/'.$estimate->id.'/print')->assertRedirect(route('login'));
    }

    public function test_edit_above_available_balance_is_rejected(): void
    {
        [$user, $link] = $this->director('ZONE-A');
        $this->actingAs($user)->post('/estimates', [
            'aip_activity_office_id' => $link,
            'form' => $this->form(),
        ])->assertSessionHasNoErrors();
        $estimate = DB::table('estimates')->first();
        $originalForm = $estimate->form_data;
        $changed = $this->form();
        $changed['title'] = 'Amount above balance';
        $changed['sections'][0]['rows'][1]['manual'] = '100000.00';
        $this->put('/estimates/'.$estimate->id, ['form' => $changed])->assertSessionHasErrors('form');
        $this->assertSame($originalForm, DB::table('estimates')->where('id', $estimate->id)->value('form_data'));
        $this->assertDatabaseCount('estimate_draft_events', 1);
    }

    public function test_a_draft_can_keep_its_programme_type_after_the_type_is_deactivated(): void
    {
        [$user, $link] = $this->director('ZONE-TYPE-A');

        $typeId = DB::table('programme_types')->insertGetId([
            'code' => 'WORKSHOP',
            'name' => 'Workshop',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $form = $this->form();
        $form['programme_type_id'] = $typeId;

        $this->actingAs($user)
            ->post('/estimates', [
                'aip_activity_office_id' => $link,
                'form' => $form,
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

        $this->assertSame($typeId, $saved['programme_type_id']);
        $this->assertSame('Workshop', $saved['programme_type_name']);

        // Change the master record after the draft has been saved.
        DB::table('programme_types')
            ->where('id', $typeId)
            ->update([
                'name' => 'Renamed workshop',
                'is_active' => false,
                'updated_at' => now(),
            ]);

        $form['title'] = 'Updated draft';

        $this->put('/estimates/'.$estimate->id, [
            'form' => $form,
        ])->assertSessionHasNoErrors();

        $updated = json_decode(
            DB::table('estimates')
                ->where('id', $estimate->id)
                ->value('form_data'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $this->assertSame($typeId, $updated['programme_type_id']);
        $this->assertSame('Workshop', $updated['programme_type_name']);
        $this->assertSame('Updated draft', $updated['title']);
    }

    public function test_a_new_draft_cannot_select_an_inactive_programme_type(): void
    {
        [$user, $link] = $this->director('ZONE-TYPE-B');

        $typeId = DB::table('programme_types')->insertGetId([
            'code' => 'INACTIVE-TYPE',
            'name' => 'Inactive type',
            'is_active' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $form = $this->form();
        $form['programme_type_id'] = $typeId;

        $this->actingAs($user)
            ->post('/estimates', [
                'aip_activity_office_id' => $link,
                'form' => $form,
            ])
            ->assertSessionHasErrors('form.programme_type_id');

        $this->assertDatabaseCount('estimates', 0);
        $this->assertDatabaseCount('estimate_draft_events', 0);
    }

}
