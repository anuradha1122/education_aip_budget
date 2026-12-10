<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AipAllocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AllocationHoldProtectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_allocation_cannot_be_reduced_below_held_estimates(): void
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
            'code' => 'HOLD-OFFICE',
            'name' => 'Hold Office',
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => '101',
            'description' => 'Hold protection test',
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

        DB::table('estimates')->insert([
            'title' => 'Approved estimate',
            'aip_activity_office_id' => $assignment,
            'draft_status' => 'approved',
            'form_data' => json_encode([
                // Rs. 60,000 is on hold.
                'total_in_cents' => '6000000',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $service = app(AipAllocationService::class);

        try {
            $service->save(
                $assignment,
                '59999.99',
                $admin,
                1,
                'Test reduction'
            );

            $this->fail('Expected the allocation reduction to fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'amount',
                $exception->errors()
            );
        }

        $this->assertDatabaseHas('aip_allocations', [
            'aip_activity_office_id' => $assignment,
            'revision' => 1,
        ]);

        $this->assertEquals(
            '100000.00',
            DB::table('aip_allocations')
                ->where('aip_activity_office_id', $assignment)
                ->value('amount')
        );

        $this->assertDatabaseCount('aip_allocation_events', 0);

        // An allocation exactly equal to the held amount is allowed.
        $service->save(
            $assignment,
            '60000.00',
            $admin,
            1,
            'Test reduction'
        );

        $this->assertDatabaseHas('aip_allocations', [
            'aip_activity_office_id' => $assignment,
            'revision' => 2,
        ]);

        $this->assertEquals(
            60000,
            (float) DB::table('aip_allocations')
                ->where('aip_activity_office_id', $assignment)
                ->value('amount')
        );

        $this->assertDatabaseCount('aip_allocation_events', 1);
    }
}