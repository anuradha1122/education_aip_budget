<?php

namespace Tests\Feature;

use App\Services\EstimateActivityFundingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EstimateActivityFundingRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_blank_fund_and_vote_are_filled_from_aip(): void
    {
        $assignment = $this->fundedAssignment();

        $form = app(EstimateActivityFundingService::class)
            ->applyToForm($assignment, [
                'title' => 'Test programme',
                'fund' => '',
                'vote' => '',
            ]);

        $this->assertSame('Test programme', $form['title']);
        $this->assertSame('PF — Provincial Fund', $form['fund']);
        $this->assertSame('001 — Education', $form['vote']);
    }

    public function test_matching_codes_are_accepted_and_saved_as_labels(): void
    {
        $assignment = $this->fundedAssignment();

        $form = app(EstimateActivityFundingService::class)
            ->applyToForm($assignment, [
                'fund' => 'PF',
                'vote' => '001',
            ]);

        $this->assertSame('PF — Provincial Fund', $form['fund']);
        $this->assertSame('001 — Education', $form['vote']);
    }

    public function test_different_fund_and_vote_are_rejected(): void
    {
        $assignment = $this->fundedAssignment();

        try {
            app(EstimateActivityFundingService::class)
                ->applyToForm($assignment, [
                    'fund' => 'WB',
                    'vote' => '002',
                ]);

            $this->fail('Different fund and vote must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('form.fund', $exception->errors());
            $this->assertArrayHasKey('form.vote', $exception->errors());
        }
    }

    private function fundedAssignment(): int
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