<?php

namespace Tests\Feature;

use App\Services\SubjectSummaryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SubjectSummaryServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_summary_groups_a_shared_subject_by_office(): void
    {
        $year = $this->year(2027);
        $otherYear = $this->year(2028);
        $subject = $this->subject('SCI');
        $otherSubject = $this->subject('MATH');
        $officeA = $this->office('A');
        $officeB = $this->office('B');

        $first = $this->assignment($year, $officeA, $subject, '101');
        $second = $this->assignment($year, $officeB, $subject, '102');

        // These records must not appear in the selected subject and year.
        $this->assignment($otherYear, $officeA, $subject, '103');
        $this->assignment($year, $officeA, $otherSubject, '104');

        $this->allocation($first, '1000.00');
        $this->allocation($second, '500.00');

        $held = $this->estimate($first, '20000');
        $actual = $this->estimate($second, '10000');

        DB::table('programme_actuals')->insert([
            'estimate_id' => $actual,
            'status' => 'approved',
            'expenditure_amount' => '60.00',
            'stationery_amount' => '10.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $summary = app(SubjectSummaryService::class)
            ->forSubject($subject, $year);

        $this->assertSame('SCI', $summary['subject']['code']);
        $this->assertCount(2, $summary['offices']);
        $this->assertSame(2, $summary['totals']['activity_count']);
        $this->assertSame(0, $summary['totals']['missing_allocation_count']);
        $this->assertSame('150000', $summary['totals']['allocation_cents']);
        $this->assertSame('7000', $summary['totals']['expenditure_cents']);
        $this->assertSame('20000', $summary['totals']['held_cents']);
        $this->assertSame('123000', $summary['totals']['available_cents']);

        $this->assertDatabaseHas('estimates', [
            'id' => $held,
            'draft_status' => 'approved',
        ]);
    }

    public function test_missing_allocation_makes_complete_totals_unknown(): void
    {
        $year = $this->year(2027);
        $subject = $this->subject('SCI');
        $office = $this->office('A');

        $this->assignment($year, $office, $subject, '101');

        $summary = app(SubjectSummaryService::class)
            ->forSubject($subject, $year);

        $this->assertSame(1, $summary['totals']['activity_count']);
        $this->assertSame(1, $summary['totals']['missing_allocation_count']);
        $this->assertNull($summary['totals']['allocation_cents']);
        $this->assertNull($summary['totals']['available_cents']);
        $this->assertSame('0', $summary['totals']['expenditure_cents']);
        $this->assertSame('0', $summary['totals']['held_cents']);

        $this->assertNull(
            $summary['offices'][0]['totals']['available_cents']
        );
    }

    private function year(int $year): int
    {
        return DB::table('financial_years')->insertGetId([
            'year' => $year,
            'start_date' => $year.'-01-01',
            'end_date' => $year.'-12-31',
            'is_closed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function subject(string $code): int
    {
        return DB::table('subjects')->insertGetId([
            'office_id' => null,
            'code' => $code,
            'name' => 'Subject '.$code,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function office(string $code): int
    {
        return DB::table('offices')->insertGetId([
            'code' => 'OFF-'.$code,
            'name' => 'Office '.$code,
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function assignment(
        int $year,
        int $office,
        int $subject,
        string $number
    ): int {
        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => $number,
            'description' => 'Activity '.$number,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('aip_activity_offices')->insertGetId([
            'aip_activity_id' => $activity,
            'office_id' => $office,
            'subject_id' => $subject,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function allocation(int $assignment, string $amount): void
    {
        DB::table('aip_allocations')->insert([
            'aip_activity_office_id' => $assignment,
            'amount' => $amount,
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function estimate(int $assignment, string $totalCents): int
    {
        return DB::table('estimates')->insertGetId([
            'title' => 'Approved estimate',
            'aip_activity_office_id' => $assignment,
            'draft_status' => 'approved',
            'form_data' => json_encode([
                'total_in_cents' => $totalCents,
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}