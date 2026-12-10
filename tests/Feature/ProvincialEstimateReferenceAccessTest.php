<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProvincialEstimateReferenceAccessTest extends TestCase
{
    use RefreshDatabase;

    private function createEstimate(
        int $year,
        string $officeCode,
        string $officeType,
        string $activityNumber
    ): array {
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

        $reference = '2027/'.$officeCode.'/EST/0001';

        $estimate = DB::table('estimates')->insertGetId([
            'title' => 'Estimate '.$officeCode,
            'aip_activity_office_id' => $assignment,
            'reference' => $reference,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'id' => $estimate,
            'reference' => $reference,
        ];
    }

    public function test_provincial_admin_can_access_only_provincial_references(): void
    {
        $year = DB::table('financial_years')->insertGetId([
            'year' => 2027,
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'is_closed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $province = $this->createEstimate(
            $year,
            'PDE',
            'provincial',
            '101'
        );

        $zone = $this->createEstimate(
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
            ->get('/estimate-references')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('estimate-references/index')
                ->has('estimates.data', 1)
                ->where('estimates.data.0.id', $province['id'])
            );

        // A direct correction of a zonal reference must be blocked.
        $this->put('/estimate-references/'.$zone['id'], [
            'sequence' => 2,
            'current_reference' => $zone['reference'],
            'reason' => 'Test correction',
        ])->assertForbidden();

        $this->assertDatabaseHas('estimates', [
            'id' => $zone['id'],
            'reference' => $zone['reference'],
        ]);

        $this->assertDatabaseMissing(
            'estimate_reference_corrections',
            ['estimate_id' => $zone['id']]
        );

        // Correction of the provincial-office reference is allowed.
        $this->put('/estimate-references/'.$province['id'], [
            'sequence' => 2,
            'current_reference' => $province['reference'],
            'reason' => 'Test correction',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('estimates', [
            'id' => $province['id'],
            'reference' => '2027/PDE/EST/0002',
        ]);

        $this->get('/estimate-references/history')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('estimate-references/history')
                ->has('events.data', 1)
                ->where(
                    'events.data.0.estimate_id',
                    $province['id']
                )
            );

        // The system administrator can still see both offices.
        $systemAdmin = User::factory()->create();
        $systemAdmin->forceFill(['is_admin' => true])->save();

        $this->actingAs($systemAdmin)
            ->get('/estimate-references')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('estimates.data', 2)
            );
    }
}