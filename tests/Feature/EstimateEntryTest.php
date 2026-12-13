<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EstimateEntryTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_and_regular_users_cannot_access_estimate_entry(): void
    {
        $this->get('/estimates/create')
            ->assertRedirect(route('login'));

        $this->post('/estimates', [])
            ->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create());

        $this->get('/estimates/create')->assertForbidden();
        $this->post('/estimates', [])->assertForbidden();
        $this->get('/estimates/1')->assertForbidden();
    }

    public function test_an_administrator_can_save_and_view_a_calculated_draft(): void
    {
        $admin = $this->administrator();
        $assignment = $this->assignment();

        DB::table('estimate_circular_settings')->insert([
            'id' => 1,
            'rule_paragraph' => 'Default example',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get('/estimates/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('estimates/create')
                ->where('defaultCircularParagraph', 'Default example')
            );

        $form = $this->form();

        // Client totals must not replace the server calculation.
        $form['total_in_cents'] = '1';

        $response = $this->post('/estimates', [
            'aip_activity_office_id' => $assignment,
            'form' => $form,
        ]);

        $estimate = DB::table('estimates')->first();

        $this->assertNotNull($estimate);

        $response
            ->assertRedirect(route('estimates.show', $estimate->id))
            ->assertSessionHasNoErrors();

        $this->get('/estimates/'.$estimate->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('estimates/draft-show')
                ->where('form.total_in_cents', '150000')
                ->where('form.circular_paragraph', 'Edited example')
                ->where('form.fund', 'PF — Provincial Fund')
                ->where('form.vote', '001 — Education')
                ->has('form.sections.0.rows', 1)
            );

        $this->assertDatabaseCount('estimate_draft_events', 1);
    }

    public function test_invalid_estimate_does_not_save(): void
    {
        $admin = $this->administrator();
        $assignment = $this->assignment();

        $form = $this->form();
        $form['title'] = '';
        $form['sections'] = [];

        $this->actingAs($admin)
            ->post('/estimates', [
                'aip_activity_office_id' => $assignment,
                'form' => $form,
            ])
            ->assertSessionHasErrors(['title', 'sections']);

        $this->assertDatabaseCount('estimates', 0);
        $this->assertDatabaseCount('estimate_draft_events', 0);
    }

    public function test_overflow_is_reported_without_saving(): void
    {
        $admin = $this->administrator();
        $assignment = $this->assignment();

        $form = $this->form();

        $form['sections'][0]['rows'][0] = [
            'description' => 'Large amount',
            'mode' => 'calculated',
            'rate' => '1000000000',
            'quantity' => '1000000',
            'people' => '1000000',
            'manual' => '',
        ];

        $this->actingAs($admin)
            ->post('/estimates', [
                'aip_activity_office_id' => $assignment,
                'form' => $form,
            ])
            ->assertSessionHasErrors('sections');

        $this->assertDatabaseCount('estimates', 0);
        $this->assertDatabaseCount('estimate_draft_events', 0);
    }

    private function administrator(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        return $admin;
    }

    private function form(): array
    {
        return [
            'title' => 'Example programme',
            'circular_paragraph' => 'Edited example',
            'fund' => '',
            'vote' => '',
            'sections' => [[
                'title' => 'Expenses',
                'rows' => [[
                    'description' => 'Example item',
                    'mode' => 'calculated',
                    'rate' => '750.00',
                    'quantity' => '2',
                    'people' => '1',
                    'manual' => '',
                ]],
            ]],
        ];
    }

    private function assignment(): int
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
            'code' => 'ZEO-RAT',
            'name' => 'Rathnapura',
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => '1',
            'description' => 'Example',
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
            'amount' => '10000.00',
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

        return $assignment;
    }
}