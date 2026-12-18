<?php

namespace Tests\Feature;

use App\Services\SubjectSummaryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BudgetSummaryServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_year_summary_includes_all_subjects_and_unassigned_activities(): void
    {
        [$year, $officeA, $officeB, $science, $maths] = $this->fixtures();

        $this->assignment($year, $officeA, $science, '101', '100.00');
        $this->assignment($year, $officeA, $maths, '102', '200.00');
        $this->assignment($year, $officeB, null, '103', '300.00');

        $report = app(SubjectSummaryService::class)->forYear($year);

        $this->assertNull($report['subject']);
        $this->assertCount(2, $report['offices']);
        $this->assertSame(3, $report['totals']['activity_count']);
        $this->assertSame('60000', $report['totals']['allocation_cents']);
        $this->assertSame('60000', $report['totals']['available_cents']);

        $this->assertNull(
            $report['offices'][1]['activities'][0]['subject_code']
        );
    }

    public function test_office_and_subject_filters_limit_totals(): void
    {
        [$year, $officeA, $officeB, $science, $maths] = $this->fixtures();

        $this->assignment($year, $officeA, $science, '101', '100.00');
        $this->assignment($year, $officeA, $maths, '102', '200.00');
        $this->assignment($year, $officeB, $science, '103', '300.00');

        $service = app(SubjectSummaryService::class);

        $officeReport = $service->forYear($year, null, $officeA);

        $this->assertCount(1, $officeReport['offices']);
        $this->assertSame(2, $officeReport['totals']['activity_count']);
        $this->assertSame(
            '30000',
            $officeReport['totals']['allocation_cents']
        );

        $subjectReport = $service->forYear($year, $science);

        $this->assertCount(2, $subjectReport['offices']);
        $this->assertSame(2, $subjectReport['totals']['activity_count']);
        $this->assertSame(
            '40000',
            $subjectReport['totals']['allocation_cents']
        );

        $combinedReport = $service->forYear($year, $science, $officeA);

        $this->assertCount(1, $combinedReport['offices']);
        $this->assertSame(1, $combinedReport['totals']['activity_count']);
        $this->assertSame(
            '10000',
            $combinedReport['totals']['allocation_cents']
        );
    }

    private function fixtures(): array
    {
        $year = DB::table('financial_years')->insertGetId([
            'year' => 2027,
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'is_closed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $officeA = $this->office('A');
        $officeB = $this->office('B');
        $science = $this->subject('SCI');
        $maths = $this->subject('MATH');

        return [$year, $officeA, $officeB, $science, $maths];
    }

    private function office(string $suffix): int
    {
        return DB::table('offices')->insertGetId([
            'code' => 'OFF-'.$suffix,
            'name' => 'Office '.$suffix,
            'type' => 'zonal',
            'is_active' => true,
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

    private function assignment(
        int $year,
        int $office,
        ?int $subject,
        string $number,
        string $allocation
    ): void {
        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => $number,
            'description' => 'Activity '.$number,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $link = DB::table('aip_activity_offices')->insertGetId([
            'aip_activity_id' => $activity,
            'office_id' => $office,
            'subject_id' => $subject,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('aip_allocations')->insert([
            'aip_activity_office_id' => $link,
            'amount' => $allocation,
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}