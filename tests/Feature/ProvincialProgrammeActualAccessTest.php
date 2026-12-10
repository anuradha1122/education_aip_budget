<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProvincialProgrammeActualAccessTest extends TestCase
{
    use RefreshDatabase;

    private function createApprovedEstimate(
        int $year,
        string $code,
        string $type,
        string $activityNumber
    ): int {
        $office = DB::table('offices')->insertGetId([
            'code' => $code,
            'name' => $code,
            'type' => $type,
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

        DB::table('aip_allocations')->insert([
            'aip_activity_office_id' => $assignment,
            'amount' => '100000.00',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('estimates')->insertGetId([
            'title' => 'Estimate '.$code,
            'aip_activity_office_id' => $assignment,
            'draft_status' => 'approved',
            'form_data' => json_encode([
                'total_in_cents' => '3000000',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_provincial_admin_can_manage_only_provincial_actuals(): void
    {
        $year = DB::table('financial_years')->insertGetId([
            'year' => 2027,
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'is_closed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $province = $this->createApprovedEstimate(
            $year,
            'PDE',
            'provincial',
            '101'
        );

        $zone = $this->createApprovedEstimate(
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
            ->get('/programme-actuals')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('programme-actuals/index')
                ->where('permissions.view_programme_actuals', true)
                ->where('canEdit', true)
                ->has('estimates.data', 1)
                ->where('estimates.data.0.id', $province)
            );

        $this->get('/programme-actuals/'.$province)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('canEdit', true)
            );

        $this->get('/programme-actuals/'.$zone)
            ->assertNotFound();

        $this->put('/programme-actuals/'.$zone, [
            'expenditure_amount' => '1000.00',
            'stationery_amount' => null,
        ])->assertNotFound();

        $this->assertDatabaseMissing('programme_actuals', [
            'estimate_id' => $zone,
        ]);

        $this->put('/programme-actuals/'.$province, [
            'teachers' => '10',
            'expenditure_amount' => '24000.00',
            'stationery_amount' => '1000.00',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('programme_actuals', [
            'estimate_id' => $province,
            'teachers' => 10,
            'status' => 'approved',
            'created_by' => $provincialAdmin->id,
        ]);

        $this->assertDatabaseCount('programme_actual_events', 1);

        // The system administrator can view and save across offices.
        $systemAdmin = User::factory()->create();
        $systemAdmin->forceFill(['is_admin' => true])->save();

        $this->actingAs($systemAdmin)
            ->get('/programme-actuals')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('permissions.view_programme_actuals', true)
                ->where('canEdit', true)
                ->has('estimates.data', 2)
            );

        $this->put('/programme-actuals/'.$zone, [
            'expenditure_amount' => '1000.00',
            'stationery_amount' => null,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('programme_actuals', [
            'estimate_id' => $zone,
            'created_by' => $systemAdmin->id,
            'status' => 'approved',
        ]);

        $this->assertDatabaseCount('programme_actual_events', 2);
    }
}