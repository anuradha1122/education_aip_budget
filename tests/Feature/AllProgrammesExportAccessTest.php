<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class AllProgrammesExportAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_cannot_download_the_report(): void
    {
        $this->get('/subject-summary/export/all-programmes?financial_year_id=1')
            ->assertRedirect(route('login'));
    }

    public function test_a_regular_user_cannot_download_the_report(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/subject-summary/export/all-programmes?financial_year_id=1')
            ->assertForbidden();
    }

    public function test_provincial_admin_can_export_both_offices(): void
    {
        $data = $this->fixtures();

        $user = $this->userWithRole('provincial_admin', null);

        $response = $this->actingAs($user)
            ->get($this->url($data['year']));

        $response->assertOk();
        $response->assertDownload('all-programmes.xlsx');

        $this->withWorkbook($response->streamedContent(), function ($book) {
            $this->assertSame(
                ['ALL PROGRAMMES'],
                $book->getSheetNames()
            );

            $sheet = $book->getActiveSheet();

            $this->assertSame('OFF-A', $sheet->getCell('A2')->getValue());
            $this->assertSame('Programme A', $sheet->getCell('N2')->getValue());
            $this->assertSame('OFF-B', $sheet->getCell('A3')->getValue());
            $this->assertSame('Programme B', $sheet->getCell('N3')->getValue());
        });
    }

    public function test_zonal_admin_cannot_export_another_office_by_changing_the_url(): void
    {
        $data = $this->fixtures();

        $user = $this->userWithRole('zonal_admin', $data['office_a']);

        $response = $this->actingAs($user)
            ->get(
                $this->url($data['year']).
                '&office_id='.$data['office_b']
            );

        $response->assertOk();
        $response->assertDownload('all-programmes.xlsx');

        $this->withWorkbook($response->streamedContent(), function ($book) {
            $sheet = $book->getActiveSheet();

            $this->assertSame('OFF-A', $sheet->getCell('A2')->getValue());
            $this->assertSame('Programme A', $sheet->getCell('N2')->getValue());
            $this->assertNull($sheet->getCell('A3')->getValue());
            $this->assertNull($sheet->getCell('N3')->getValue());
        });
    }

    public function test_subject_director_can_export_only_their_assigned_activities(): void
    {
        $data = $this->fixtures();

        // Add another programme in the director's office.
        $this->programme(
            $data['year'],
            $data['office_a'],
            '103',
            'Another officer programme'
        );

        $designation = DB::table('designations')->insertGetId([
            'code' => 'REPORT-DIR',
            'name' => 'Subject Director',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $officer = DB::table('officers')->insertGetId([
            'office_id' => $data['office_a'],
            'designation_id' => $designation,
            'name' => 'Report director',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = $this->userWithRole(
            'subject_director',
            $data['office_a']
        );

        DB::table('user_officer_links')->insert([
            'user_id' => $user->id,
            'officer_id' => $officer,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activityA = DB::table('aip_activities')
            ->where('financial_year_id', $data['year'])
            ->where('activity_number', '101')
            ->value('id');

        DB::table('aip_activity_offices')
            ->where('aip_activity_id', $activityA)
            ->where('office_id', $data['office_a'])
            ->update(['officer_id' => $officer]);

        $response = $this->actingAs($user)
            ->get(
                $this->url($data['year']).
                '&office_id='.$data['office_b']
            );

        $response->assertOk();
        $response->assertDownload('all-programmes.xlsx');

        $this->withWorkbook($response->streamedContent(), function ($book) {
            $sheet = $book->getActiveSheet();

            $this->assertSame('OFF-A', $sheet->getCell('A2')->getValue());
            $this->assertSame('Programme A', $sheet->getCell('N2')->getValue());
            $this->assertNull($sheet->getCell('A3')->getValue());
            $this->assertNull($sheet->getCell('N3')->getValue());
        });
    }

    public function test_export_shows_subject_balances_by_fund(): void
    {
        $data = $this->fixtures();

        // Add a second activity in Office A.
        $this->programme(
            $data['year'],
            $data['office_a'],
            '103',
            'Programme C'
        );

        $subject = DB::table('subjects')->insertGetId([
            'office_id' => null,
            'code' => 'SCI',
            'name' => 'Science',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $fundPf = DB::table('funds')->insertGetId([
            'code' => 'PF',
            'name' => 'Provincial Fund',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $fundWb = DB::table('funds')->insertGetId([
            'code' => 'WB',
            'name' => 'World Bank',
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

        foreach ([
            '101' => $fundPf,
            '103' => $fundWb,
        ] as $number => $fundId) {
            $activityId = DB::table('aip_activities')
                ->where('financial_year_id', $data['year'])
                ->where('activity_number', $number)
                ->value('id');

            $this->assertNotNull($activityId);

            DB::table('aip_activity_offices')
                ->where('aip_activity_id', $activityId)
                ->where('office_id', $data['office_a'])
                ->update(['subject_id' => $subject]);

            DB::table('aip_activity_funding_entries')->insert([
                'aip_activity_id' => $activityId,
                'fund_id' => $fundId,
                'vote_id' => $vote,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $user = $this->userWithRole('provincial_admin', null);

        $response = $this->actingAs($user)
            ->get(
                $this->url($data['year']).
                '&office_id='.$data['office_a'].
                '&subject_id='.$subject
            );

        $response->assertOk();
        $response->assertDownload('all-programmes.xlsx');

        $this->withWorkbook($response->streamedContent(), function ($book) {
            $sheet = $book->getActiveSheet();

            $this->assertSame(
                'PSDG / PF balance (Rs.)',
                $sheet->getCell('J1')->getValue()
            );

            $this->assertSame(
                'WB balance (Rs.)',
                $sheet->getCell('K1')->getValue()
            );

            $this->assertSame(
                'ADB balance (Rs.)',
                $sheet->getCell('L1')->getValue()
            );

            $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC, $sheet->getCell('J2')->getDataType());

            // Each activity has Rs. 1,000 allocation and an approved
            // Rs. 500 estimate on hold, leaving Rs. 500 available.
            $this->assertEquals(500.0, $sheet->getCell('J2')->getValue());
            $this->assertEquals(500.0, $sheet->getCell('K2')->getValue());
            $this->assertEquals(0.0, $sheet->getCell('L2')->getValue());

            // The same subject totals repeat on the second programme row.
            $this->assertEquals(500.0, $sheet->getCell('J3')->getValue());
            $this->assertEquals(500.0, $sheet->getCell('K3')->getValue());
            $this->assertEquals(0.0, $sheet->getCell('L3')->getValue());
        });
    }

    private function url(int $year): string
    {
        return '/subject-summary/export/all-programmes?'.
            http_build_query(['financial_year_id' => $year]);
    }

    private function userWithRole(string $role, ?int $officeId): User
    {
        $user = User::factory()->create();

        DB::table('user_access_assignments')->insert([
            'user_id' => $user->id,
            'role' => $role,
            'office_id' => $officeId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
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

        $this->programme($year, $officeA, '101', 'Programme A');
        $this->programme($year, $officeB, '102', 'Programme B');

        return [
            'year' => $year,
            'office_a' => $officeA,
            'office_b' => $officeB,
        ];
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

    private function programme(
        int $year,
        int $office,
        string $number,
        string $title
    ): void {
        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => $number,
            'description' => 'Activity '.$number,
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
            'amount' => '1000.00',
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('estimates')->insert([
            'title' => $title,
            'aip_activity_office_id' => $assignment,
            'draft_status' => 'approved',
            'form_data' => json_encode([
                'title' => $title,
                'fund' => 'PF',
                'vote' => '001',
                'total_in_cents' => '50000',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function withWorkbook(string $contents, callable $check): void
    {
        $path = tempnam(sys_get_temp_dir(), 'programme_report_');

        $this->assertNotFalse($path);

        try {
            file_put_contents($path, $contents);

            $book = IOFactory::createReader('Xlsx')->load($path);

            try {
                $check($book);
            } finally {
                $book->disconnectWorksheets();
            }
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}