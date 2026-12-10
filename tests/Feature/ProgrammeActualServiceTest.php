<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ActivityBalanceService;
use App\Services\ProgrammeActualService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ProgrammeActualServiceTest extends TestCase
{
    use RefreshDatabase;

    private function setupEstimate(
        string $status = 'approved'
    ): array {
        $year = DB::table('financial_years')->insertGetId([
            'year' => 2027,
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'is_closed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $office = DB::table('offices')->insertGetId([
            'code' => 'ACTUAL-TEST',
            'name' => 'Actual Test Office',
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => '101',
            'description' => 'Actual test activity',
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

        $estimate = DB::table('estimates')->insertGetId([
            'title' => 'Actual test estimate',
            'aip_activity_office_id' => $assignment,
            'draft_status' => $status,
            'form_data' => json_encode([
                // Approved estimate total: Rs. 30,000.
                'total_in_cents' => '3000000',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $admin = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $admin->id,
            'role' => 'zonal_admin',
            'office_id' => $office,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'year' => $year,
            'office' => $office,
            'assignment' => $assignment,
            'estimate' => $estimate,
            'admin' => $admin,
        ];
    }

    public function test_zonal_admin_can_save_actuals_and_release_hold(): void
    {
        $test = $this->setupEstimate();

        $before = app(ActivityBalanceService::class)
            ->forAssignment($test['assignment']);

        $this->assertSame(3000000, $before['held_cents']);
        $this->assertSame(7000000, $before['available_cents']);

        app(ProgrammeActualService::class)->save(
            $test['estimate'],
            [
                'teachers' => '10',
                'students' => '25',
                'expenditure_amount' => '24000.00',
                'stationery_amount' => '1000.00',
            ],
            $test['admin']
        );

        $actual = DB::table('programme_actuals')
            ->where('estimate_id', $test['estimate'])
            ->first();

        $this->assertNotNull($actual);
        $this->assertSame(10, (int) $actual->teachers);
        $this->assertSame(25, (int) $actual->students);
        $this->assertSame('approved', $actual->status);
        $this->assertSame(
            $test['admin']->id,
            (int) $actual->created_by
        );

        $this->assertDatabaseHas('programme_actual_events', [
            'programme_actual_id' => $actual->id,
            'actor_id' => $test['admin']->id,
            'action' => 'created',
        ]);

        $balance = app(ActivityBalanceService::class)
            ->forAssignment($test['assignment']);

        $this->assertSame(2500000, $balance['expenditure_cents']);
        $this->assertSame(0, $balance['held_cents']);
        $this->assertSame(7500000, $balance['available_cents']);
    }

    public function test_actuals_can_be_updated_without_double_counting(): void
    {
        $test = $this->setupEstimate();

        $service = app(ProgrammeActualService::class);

        $service->save(
            $test['estimate'],
            [
                'teachers' => '10',
                'expenditure_amount' => '24000.00',
                'stationery_amount' => '1000.00',
            ],
            $test['admin']
        );

        $service->save(
            $test['estimate'],
            [
                'teachers' => '12',
                'expenditure_amount' => '20000.00',
                'stationery_amount' => null,
            ],
            $test['admin']
        );

        $actual = DB::table('programme_actuals')
            ->where('estimate_id', $test['estimate'])
            ->first();

        $this->assertDatabaseCount('programme_actuals', 1);
        $this->assertSame(12, (int) $actual->teachers);
        $this->assertNull($actual->stationery_amount);

        $this->assertDatabaseCount('programme_actual_events', 2);

        $this->assertDatabaseHas('programme_actual_events', [
            'programme_actual_id' => $actual->id,
            'actor_id' => $test['admin']->id,
            'action' => 'updated',
        ]);

        $balance = app(ActivityBalanceService::class)
            ->forAssignment($test['assignment']);

        $this->assertSame(2000000, $balance['expenditure_cents']);
        $this->assertSame(0, $balance['held_cents']);
        $this->assertSame(8000000, $balance['available_cents']);
    }

    public function test_amount_above_estimate_is_rejected_without_writes(): void
    {
        $test = $this->setupEstimate();

        try {
            app(ProgrammeActualService::class)->save(
                $test['estimate'],
                [
                    'expenditure_amount' => '29000.00',
                    'stationery_amount' => '1000.01',
                ],
                $test['admin']
            );

            $this->fail('Expected the actual amount to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'expenditure_amount',
                $exception->errors()
            );
        }

        $this->assertDatabaseCount('programme_actuals', 0);
        $this->assertDatabaseCount('programme_actual_events', 0);

        $balance = app(ActivityBalanceService::class)
            ->forAssignment($test['assignment']);

        $this->assertSame(3000000, $balance['held_cents']);
        $this->assertSame(7000000, $balance['available_cents']);
    }

    public function test_actuals_require_an_approved_estimate(): void
    {
        $test = $this->setupEstimate('submitted');

        try {
            app(ProgrammeActualService::class)->save(
                $test['estimate'],
                [
                    'expenditure_amount' => '1000.00',
                    'stationery_amount' => null,
                ],
                $test['admin']
            );

            $this->fail('Expected the submitted estimate to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('actual', $exception->errors());
        }

        $this->assertDatabaseCount('programme_actuals', 0);
        $this->assertDatabaseCount('programme_actual_events', 0);
    }

    public function test_another_offices_zonal_admin_cannot_save_actuals(): void
    {
        $test = $this->setupEstimate();

        $otherOffice = DB::table('offices')->insertGetId([
            'code' => 'OTHER-OFFICE',
            'name' => 'Other Office',
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $otherAdmin = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $otherAdmin->id,
            'role' => 'zonal_admin',
            'office_id' => $otherOffice,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            app(ProgrammeActualService::class)->save(
                $test['estimate'],
                [
                    'expenditure_amount' => '1000.00',
                    'stationery_amount' => null,
                ],
                $otherAdmin
            );

            $this->fail('Expected access to be denied.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $this->assertDatabaseCount('programme_actuals', 0);
        $this->assertDatabaseCount('programme_actual_events', 0);
    }

    public function test_closed_year_rejects_actual_entry(): void
    {
        $test = $this->setupEstimate();

        DB::table('financial_years')
            ->where('id', $test['year'])
            ->update(['is_closed' => true]);

        try {
            app(ProgrammeActualService::class)->save(
                $test['estimate'],
                [
                    'expenditure_amount' => '1000.00',
                    'stationery_amount' => null,
                ],
                $test['admin']
            );

            $this->fail('Expected the closed year to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('actual', $exception->errors());
        }

        $this->assertDatabaseCount('programme_actuals', 0);
        $this->assertDatabaseCount('programme_actual_events', 0);
    }
}