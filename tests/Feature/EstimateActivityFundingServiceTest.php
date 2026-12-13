<?php

namespace Tests\Feature;

use App\Services\EstimateActivityFundingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EstimateActivityFundingServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_the_activity_fund_and_vote(): void
    {
        [$assignment, $activity] = $this->assignment();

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

        $result = app(EstimateActivityFundingService::class)
            ->forAssignment($assignment);

        $this->assertSame($fund, $result['fund_id']);
        $this->assertSame('PF', $result['fund_code']);
        $this->assertSame('PF — Provincial Fund', $result['fund_label']);

        $this->assertSame($vote, $result['vote_id']);
        $this->assertSame('001', $result['vote_code']);
        $this->assertSame('001 — Education', $result['vote_label']);
    }

    public function test_missing_funding_is_rejected(): void
    {
        [$assignment] = $this->assignment();

        try {
            app(EstimateActivityFundingService::class)
                ->forAssignment($assignment);

            $this->fail('Missing AIP funding must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'aip_activity_office_id',
                $exception->errors()
            );
        }
    }

    public function test_missing_assignment_is_rejected(): void
    {
        try {
            app(EstimateActivityFundingService::class)
                ->forAssignment(999999);

            $this->fail('A missing assignment must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'aip_activity_office_id',
                $exception->errors()
            );
        }
    }

    private function assignment(): array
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
            'code' => 'OFF-A',
            'name' => 'Office A',
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => '101',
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

        return [$assignment, $activity];
    }
}