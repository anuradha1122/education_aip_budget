<?php

namespace Tests\Feature;

use App\Services\SubjectSummaryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class SubjectSummaryScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_summary_can_be_scoped_to_one_office(): void
    {
        [$year, $subject, $officeA, $officeB] = $this->fixtures();

        $report = app(SubjectSummaryService::class)
            ->forSubject($subject, $year, $officeA);

        $this->assertCount(1, $report['offices']);
        $this->assertSame($officeA, $report['offices'][0]['office_id']);
        $this->assertSame(2, $report['totals']['activity_count']);

        $allOffices = app(SubjectSummaryService::class)
            ->forSubject($subject, $year);

        $this->assertCount(2, $allOffices['offices']);
        $this->assertSame(3, $allOffices['totals']['activity_count']);

        $this->assertSame(
            $officeB,
            $allOffices['offices'][1]['office_id']
        );
    }

    public function test_summary_can_be_scoped_to_one_officer(): void
    {
        [$year, $subject, $officeA, , $officerA] = $this->fixtures();

        $report = app(SubjectSummaryService::class)
            ->forSubject($subject, $year, $officeA, $officerA);

        $this->assertCount(1, $report['offices']);
        $this->assertSame(1, $report['totals']['activity_count']);
        $this->assertCount(1, $report['offices'][0]['activities']);
        $this->assertSame(
            '101',
            $report['offices'][0]['activities'][0]['activity_number']
        );
    }

    public function test_officer_scope_requires_an_office_scope(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(SubjectSummaryService::class)->forSubject(
            1,
            1,
            null,
            1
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

        $subject = DB::table('subjects')->insertGetId([
            'office_id' => null,
            'code' => 'SCI',
            'name' => 'Science',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $officeA = $this->office('A');
        $officeB = $this->office('B');

        $designation = DB::table('designations')->insertGetId([
            'code' => 'DIR',
            'name' => 'Director',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $officerA = $this->officer($officeA, $designation, 'A');
        $officerA2 = $this->officer($officeA, $designation, 'A2');
        $officerB = $this->officer($officeB, $designation, 'B');

        $this->assignment($year, $officeA, $subject, $officerA, '101');
        $this->assignment($year, $officeA, $subject, $officerA2, '102');
        $this->assignment($year, $officeB, $subject, $officerB, '103');

        return [$year, $subject, $officeA, $officeB, $officerA];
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

    private function officer(
        int $office,
        int $designation,
        string $suffix
    ): int {
        return DB::table('officers')->insertGetId([
            'office_id' => $office,
            'designation_id' => $designation,
            'name' => 'Officer '.$suffix,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function assignment(
        int $year,
        int $office,
        int $subject,
        int $officer,
        string $number
    ): void {
        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => $number,
            'description' => 'Activity '.$number,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('aip_activity_offices')->insert([
            'aip_activity_id' => $activity,
            'office_id' => $office,
            'subject_id' => $subject,
            'officer_id' => $officer,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}