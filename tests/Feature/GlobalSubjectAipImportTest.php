<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\OfficerSubjectAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class GlobalSubjectAipImportTest extends TestCase
{
    use RefreshDatabase;

    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    public function test_subject_without_an_office_can_be_imported_for_two_offices(): void
    {
        $this->importForTwoOffices(false);
    }

    public function test_subject_with_a_historical_office_can_be_imported_for_two_offices(): void
    {
        $this->importForTwoOffices(true);
    }

    private function importForTwoOffices(bool $useHistoricalOffice): void
    {
        $admin = User::factory()->create();
        $admin->forceFill([
            'is_admin' => true,
            'can_import_aip' => true,
        ])->save();

        $year = DB::table('financial_years')->insertGetId([
            'year' => 2027,
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'is_closed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        [$officeA, $officerA] = $this->officeAndOfficer('A');
        [$officeB, $officerB] = $this->officeAndOfficer('B');

        $subject = DB::table('subjects')->insertGetId([
            'office_id' => $useHistoricalOffice ? $officeA : null,
            'code' => 'SCI',
            'name' => 'Science',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([$officerA, $officerB] as $officer) {
            app(OfficerSubjectAssignmentService::class)->assign([
                'officer_id' => $officer,
                'subject_id' => $subject,
            ]);
        }

        DB::table('votes')->insert([
            'code' => 'V1',
            'description' => 'Vote',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('funds')->insert([
            'code' => 'PF',
            'name' => 'Fund',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin);

        foreach ([
            [$officeA, $officerA, 'A'],
            [$officeB, $officerB, 'B'],
        ] as [$office, $officer, $suffix]) {
            $file = $this->workbook($suffix);

            $data = [
                'financial_year_id' => $year,
                'office_id' => $office,
                'file' => $file,
            ];

            $this->post('/aip-activities/import/validate', $data)
                ->assertOk();

            $this->post('/aip-activities/import/save', $data)
                ->assertSessionHasNoErrors();

            $this->assertDatabaseHas('aip_activity_offices', [
                'office_id' => $office,
                'officer_id' => $officer,
                'subject_id' => $subject,
            ]);
        }

        $this->assertDatabaseCount('subjects', 1);
        $this->assertDatabaseCount('aip_activities', 1);
        $this->assertDatabaseCount('aip_activity_offices', 2);

        $activityId = DB::table('aip_activities')
            ->where('financial_year_id', $year)
            ->where('activity_number', '123')
            ->value('id');

        $this->assertDatabaseHas('aip_activity_offices', [
            'aip_activity_id' => $activityId,
            'office_id' => $officeA,
            'officer_id' => $officerA,
            'subject_id' => $subject,
        ]);

        $this->assertDatabaseHas('aip_activity_offices', [
            'aip_activity_id' => $activityId,
            'office_id' => $officeB,
            'officer_id' => $officerB,
            'subject_id' => $subject,
        ]);
    }

    private function officeAndOfficer(string $suffix): array
    {
        $office = DB::table('offices')->insertGetId([
            'code' => 'OFF-'.$suffix,
            'name' => 'Office '.$suffix,
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $designation = DB::table('designations')->insertGetId([
            'code' => 'DES-'.$suffix,
            'name' => 'Director '.$suffix,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $officer = DB::table('officers')->insertGetId([
            'office_id' => $office,
            'designation_id' => $designation,
            'name' => 'Officer '.$suffix,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$office, $officer];
    }

    private function workbook(string $suffix): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'global_aip_import_');
        $this->assertNotFalse($path);
        $this->temporaryFiles[] = $path;

        $spreadsheet = new Spreadsheet();

        try {
            $sheet = $spreadsheet->getActiveSheet();

            $sheet->fromArray([
                'Serial number',
                'Level',
                'Activity Number',
                'Activity',
                'Subject code',
                'Subject',
                'Officer',
                'Designation',
                'Vote',
                'Fund',
                'Allocation',
            ], null, 'A1');

            $sheet->fromArray([
                1,
                'Zonal',
                '123',
                'Science seminar',
                'SCI',
                'Science',
                'Officer '.$suffix,
                'Director '.$suffix,
                'V1',
                'PF',
                '100.00',
            ], null, 'A2');

            (new Xlsx($spreadsheet))->save($path);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        return new UploadedFile(
            $path,
            'aip.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }
}