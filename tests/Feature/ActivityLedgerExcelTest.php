<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Tests\TestCase;

class ActivityLedgerExcelTest extends TestCase
{
    use RefreshDatabase;

    private function createOfficeData(
        int $year,
        string $code,
        string $type,
        string $activityNumber
    ): array {
        $office = DB::table('offices')->insertGetId([
            'code' => $code,
            'name' => $code,
            'type' => $type,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $designation = DB::table('designations')->insertGetId([
            'code' => 'DIR-'.$code,
            'name' => 'Director',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $officer = DB::table('officers')->insertGetId([
            'office_id' => $office,
            'designation_id' => $designation,
            'name' => 'Officer '.$code,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => $activityNumber,
            // This text must not become an Excel formula.
            'description' => '=2+2',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $assignment = DB::table('aip_activity_offices')->insertGetId([
            'aip_activity_id' => $activity,
            'office_id' => $office,
            'officer_id' => $officer,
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
            'title' => 'Held estimate',
            'aip_activity_office_id' => $assignment,
            'draft_status' => 'approved',
            'form_data' => json_encode([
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

        $director = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $director->id,
            'role' => 'subject_director',
            'office_id' => $office,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('user_officer_links')->insert([
            'user_id' => $director->id,
            'officer_id' => $officer,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'assignment' => $assignment,
            'admin' => $admin,
            'director' => $director,
        ];
    }

    private function createTestData(): array
    {
        $year = DB::table('financial_years')->insertGetId([
            'year' => 2027,
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'is_closed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $province = $this->createOfficeData(
            $year,
            'PDE',
            'provincial',
            '101'
        );

        $zone = $this->createOfficeData(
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

        return [
            'province' => $province,
            'zone' => $zone,
            'provincial_admin' => $provincialAdmin,
        ];
    }

    public function test_excel_contains_current_balance_and_approved_estimates(): void
    {
        $data = $this->createTestData();
        $assignment = $data['zone']['assignment'];

        $response = $this->actingAs($data['provincial_admin'])
            ->get('/activity-ledger/'.$assignment.'/export/excel')
            ->assertOk()
            ->assertDownload('activity-ledger-'.$assignment.'.xlsx');

        $temporaryFile = tempnam(sys_get_temp_dir(), 'ledger-test-');

        $this->assertNotFalse($temporaryFile);

        try {
            file_put_contents(
                $temporaryFile,
                $response->streamedContent()
            );

            $book = (new Xlsx())->load($temporaryFile);

            try {
                $this->assertSame(
                    ['Balance', 'Approved estimates'],
                    $book->getSheetNames()
                );

                $balance = $book->getSheetByName('Balance');

                $this->assertSame(
                    '100000.00',
                    $balance->getCell('B6')->getValue()
                );

                $this->assertSame(
                    '0.00',
                    $balance->getCell('B7')->getValue()
                );

                $this->assertSame(
                    '30000.00',
                    $balance->getCell('B8')->getValue()
                );

                $this->assertSame(
                    '70000.00',
                    $balance->getCell('B9')->getValue()
                );

                $this->assertSame(
                    '=2+2',
                    $balance->getCell('B5')->getValue()
                );

                $this->assertSame(
                    DataType::TYPE_STRING,
                    $balance->getCell('B5')->getDataType()
                );

                $estimates = $book->getSheetByName(
                    'Approved estimates'
                );

                $this->assertSame(
                    'Held estimate',
                    $estimates->getCell('B2')->getValue()
                );

                $this->assertSame(
                    '30000.00',
                    $estimates->getCell('C2')->getValue()
                );

                $this->assertSame(
                    'On hold',
                    $estimates->getCell('D2')->getValue()
                );
            } finally {
                $book->disconnectWorksheets();
            }
        } finally {
            if (is_file($temporaryFile)) {
                unlink($temporaryFile);
            }
        }
    }

    public function test_export_respects_office_and_assignment_scope(): void
    {
        $data = $this->createTestData();

        $provinceUrl = '/activity-ledger/'.
            $data['province']['assignment'].
            '/export/excel';

        $zoneUrl = '/activity-ledger/'.
            $data['zone']['assignment'].
            '/export/excel';

        $this->get($zoneUrl)
            ->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())
            ->get($zoneUrl)
            ->assertForbidden();

        $this->actingAs($data['zone']['admin'])
            ->get($zoneUrl)
            ->assertOk();

        $this->get($provinceUrl)
            ->assertNotFound();

        $this->actingAs($data['zone']['director'])
            ->get($zoneUrl)
            ->assertOk();

        $this->get($provinceUrl)
            ->assertNotFound();

        $this->actingAs($data['provincial_admin'])
            ->get($provinceUrl)
            ->assertOk();

        $this->get($zoneUrl)
            ->assertOk();

        $systemAdmin = User::factory()->create();
        $systemAdmin->forceFill(['is_admin' => true])->save();

        $this->actingAs($systemAdmin)
            ->get($provinceUrl)
            ->assertOk();

        $this->get($zoneUrl)
            ->assertOk();
    }
}