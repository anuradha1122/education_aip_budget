<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProgrammeActualAccessTest extends TestCase
{
    use RefreshDatabase;

    private function setupOffice(string $code): array
    {
        $year = DB::table('financial_years')
            ->where('year', 2027)
            ->value('id');

        if (! $year) {
            $year = DB::table('financial_years')->insertGetId([
                'year' => 2027,
                'start_date' => '2027-01-01',
                'end_date' => '2027-12-31',
                'is_closed' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $office = DB::table('offices')->insertGetId([
            'code' => $code,
            'name' => $code,
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $designation = DB::table('designations')->insertGetId([
            'code' => 'DIR-'.$code,
            'name' => 'Director',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $officer = DB::table('officers')->insertGetId([
            'office_id' => $office,
            'designation_id' => $designation,
            'name' => 'Director '.$code,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => $code,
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
            'amount' => '100000.00',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $estimate = DB::table('estimates')->insertGetId([
            'title' => 'Estimate '.$code,
            'aip_activity_office_id' => $assignment,
            'draft_status' => 'approved',
            'form_data' => json_encode([
                'total_in_cents' => '3000000',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $zonalAdmin = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $zonalAdmin->id,
            'role' => 'zonal_admin',
            'office_id' => $office,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $director = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $director->id,
            'role' => 'subject_director',
            'office_id' => $office,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('user_officer_links')->insert([
            'user_id' => $director->id,
            'officer_id' => $officer,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'estimate' => $estimate,
            'assignment' => $assignment,
            'admin' => $zonalAdmin,
            'director' => $director,
        ];
    }

    public function test_guest_and_regular_user_cannot_access_actuals(): void
    {
        $test = $this->setupOffice('ZONE-A');

        $this->get('/programme-actuals')
            ->assertRedirect(route('login'));

        $this->get('/programme-actuals/'.$test['estimate'])
            ->assertRedirect(route('login'));

        $regularUser = User::factory()->create();

        $this->actingAs($regularUser)
            ->get('/programme-actuals')
            ->assertForbidden();

        $this->get('/programme-actuals/'.$test['estimate'])
            ->assertForbidden();

        $this->put('/programme-actuals/'.$test['estimate'], [
            'expenditure_amount' => '100.00',
        ])->assertForbidden();

        $this->assertDatabaseCount('programme_actuals', 0);
        $this->assertDatabaseCount('programme_actual_events', 0);
    }

    public function test_zonal_admin_can_save_actuals_only_for_own_office(): void
    {
        $one = $this->setupOffice('ZONE-A');
        $two = $this->setupOffice('ZONE-B');

        $this->actingAs($one['admin'])
            ->get('/programme-actuals')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('programme-actuals/index')
                ->has('estimates.data', 1)
                ->where('estimates.data.0.id', $one['estimate'])
                ->where('canEdit', true)
            );

        $this->get('/programme-actuals/'.$one['estimate'])
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('programme-actuals/show')
                ->where('estimate.id', $one['estimate'])
                ->where('canEdit', true)
            );

        $this->get('/programme-actuals/'.$two['estimate'])
            ->assertNotFound();

        $this->put('/programme-actuals/'.$two['estimate'], [
            'expenditure_amount' => '1000.00',
        ])->assertNotFound();

        $this->put('/programme-actuals/'.$one['estimate'], [
            'teachers' => '10',
            'expenditure_amount' => '24000.00',
            'stationery_amount' => '1000.00',
        ])->assertSessionHasNoErrors()
            ->assertRedirect(
                route('programme-actuals.show', $one['estimate'])
            );

        $this->assertDatabaseHas('programme_actuals', [
            'estimate_id' => $one['estimate'],
            'teachers' => 10,
            'status' => 'approved',
        ]);

        $this->assertDatabaseCount('programme_actuals', 1);
        $this->assertDatabaseCount('programme_actual_events', 1);
    }

    public function test_director_can_view_own_actuals_but_cannot_edit(): void
    {
        $one = $this->setupOffice('ZONE-A');
        $two = $this->setupOffice('ZONE-B');

        $this->actingAs($one['admin'])
            ->put('/programme-actuals/'.$one['estimate'], [
                'teachers' => '10',
                'expenditure_amount' => '24000.00',
                'stationery_amount' => '1000.00',
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($one['director'])
            ->get('/programme-actuals')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('programme-actuals/index')
                ->has('estimates.data', 1)
                ->where('estimates.data.0.id', $one['estimate'])
                ->where('canEdit', false)
            );

        $this->get('/programme-actuals/'.$one['estimate'])
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('programme-actuals/show')
                ->where('estimate.id', $one['estimate'])
                ->where('estimate.teachers', 10)
                ->where('canEdit', false)
            );

        $this->get('/programme-actuals/'.$two['estimate'])
            ->assertNotFound();

        $this->put('/programme-actuals/'.$one['estimate'], [
            'teachers' => '99',
            'expenditure_amount' => '1000.00',
        ])->assertForbidden();

        $this->assertDatabaseHas('programme_actuals', [
            'estimate_id' => $one['estimate'],
            'teachers' => 10,
        ]);

        $this->assertDatabaseCount('programme_actual_events', 1);
    }

    public function test_actuals_cannot_be_saved_for_an_unapproved_estimate(): void
    {
        $test = $this->setupOffice('ZONE-A');

        DB::table('estimates')
            ->where('id', $test['estimate'])
            ->update(['draft_status' => 'submitted']);

        $this->actingAs($test['admin'])
            ->get('/programme-actuals/'.$test['estimate'])
            ->assertNotFound();

        $this->put('/programme-actuals/'.$test['estimate'], [
            'expenditure_amount' => '1000.00',
        ])->assertNotFound();

        $this->assertDatabaseCount('programme_actuals', 0);
        $this->assertDatabaseCount('programme_actual_events', 0);
    }
}