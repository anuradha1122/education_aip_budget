<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AipAllocationTransferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AllocationTransferHoldTest extends TestCase
{
    use RefreshDatabase;

    public function test_transfer_cannot_use_held_amount(): void
    {
        $year = DB::table('financial_years')->insertGetId([
            'year' => 2027,
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'is_closed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $sourceOffice = DB::table('offices')->insertGetId([
            'code' => 'SOURCE',
            'name' => 'Source',
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $destinationOffice = DB::table('offices')->insertGetId([
            'code' => 'DESTINATION',
            'name' => 'Destination',
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => '101',
            'description' => 'Transfer hold test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $source = DB::table('aip_activity_offices')->insertGetId([
            'aip_activity_id' => $activity,
            'office_id' => $sourceOffice,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $destination = DB::table('aip_activity_offices')->insertGetId([
            'aip_activity_id' => $activity,
            'office_id' => $destinationOffice,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $fund = DB::table('funds')->insertGetId([
            'code' => 'TEST-FUND',
            'name' => 'Test fund',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $vote = DB::table('votes')->insertGetId([
            'code' => 'TEST-VOTE',
            'description' => 'Test vote',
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

        DB::table('aip_allocations')->insert([
            [
                'aip_activity_office_id' => $source,
                'amount' => '100000.00',
                'revision' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'aip_activity_office_id' => $destination,
                'amount' => '0.00',
                'revision' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        DB::table('estimates')->insert([
            'title' => 'Approved estimate',
            'aip_activity_office_id' => $source,
            'draft_status' => 'approved',
            'form_data' => json_encode([
                // Rs. 60,000 is held from the source allocation.
                'total_in_cents' => '6000000',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $service = app(AipAllocationTransferService::class);

        // Only Rs. 40,000 is available for transfer.
        try {
            $service->transfer(
                $source,
                $destination,
                '40000.01',
                'Test transfer',
                1,
                1,
                $admin
            );

            $this->fail('Expected the transfer to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'amount',
                $exception->errors()
            );
        }

        $this->assertDatabaseCount('aip_allocation_transfers', 0);
        $this->assertDatabaseCount('aip_allocation_events', 0);

        $this->assertDatabaseHas('aip_allocations', [
            'aip_activity_office_id' => $source,
            'revision' => 1,
        ]);

        $this->assertDatabaseHas('aip_allocations', [
            'aip_activity_office_id' => $destination,
            'revision' => 1,
        ]);

        $this->assertEquals(
            100000,
            (float) DB::table('aip_allocations')
                ->where('aip_activity_office_id', $source)
                ->value('amount')
        );

        $this->assertEquals(
            0,
            (float) DB::table('aip_allocations')
                ->where('aip_activity_office_id', $destination)
                ->value('amount')
        );

        // Transferring exactly the available balance is allowed.
        $service->transfer(
            $source,
            $destination,
            '40000.00',
            'Test transfer',
            1,
            1,
            $admin
        );

        $this->assertDatabaseCount('aip_allocation_transfers', 1);
        $this->assertDatabaseCount('aip_allocation_events', 2);

        $this->assertEquals(
            60000,
            (float) DB::table('aip_allocations')
                ->where('aip_activity_office_id', $source)
                ->value('amount')
        );

        $this->assertEquals(
            40000,
            (float) DB::table('aip_allocations')
                ->where('aip_activity_office_id', $destination)
                ->value('amount')
        );
    }
}