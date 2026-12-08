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

class AipImportAllocationTest extends TestCase
{
    use RefreshDatabase;

    private function year(): int
    {
        return DB::table('financial_years')->insertGetId([
            'year' => 2027, 'start_date' => '2027-01-01', 'end_date' => '2027-12-31',
            'is_closed' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function office(string $code): array
    {
        $office = DB::table('offices')->insertGetId([
            'code' => 'OFF-'.$code, 'name' => 'Office '.$code, 'type' => 'zonal',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $designation = DB::table('designations')->insertGetId([
            'code' => 'DES-'.$code, 'name' => 'Director '.$code, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $officer = DB::table('officers')->insertGetId([
            'office_id' => $office, 'designation_id' => $designation, 'name' => 'Officer '.$code,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $subject = DB::table('subjects')->insertGetId([
            'office_id' => $office, 'code' => 'SCI-'.$code, 'name' => 'Science',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        app(OfficerSubjectAssignmentService::class)->assign(['officer_id' => $officer, 'subject_id' => $subject]);
        return [$office, $officer, $subject];
    }

    private function masterFunding(): void
    {
        DB::table('votes')->insert(['code' => 'V1', 'description' => 'Vote', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('funds')->insert(['code' => 'PF', 'name' => 'Fund', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function admin(bool $allowed = true): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => true, 'can_import_aip' => $allowed])->save();
        return $user;
    }

    private function workbook(array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(['Serial number', 'Level', 'Activity Number', 'Activity', 'Subject code', 'Subject', 'Officer', 'Designation', 'Vote', 'Fund', 'Allocation'], null, 'A1');
        foreach ($rows as $index => $row) {
            $sheet->fromArray($row, null, 'A'.($index + 2));
        }
        $path = tempnam(sys_get_temp_dir(), 'aip-save-');
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();
        return new UploadedFile($path, 'aip.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function row(string $code, string $number = '123', string $level = 'Zonal'): array
    {
        return [1, $level, $number, 'Science seminar', 'SCI-'.$code, 'Science', 'Officer '.$code, 'Director '.$code, 'V1', 'PF'];
    }

    public function test_combined_import_records_zero_and_preserves_blank_then_admin_edits_and_checks_history(): void
    {
        $year = $this->year(); [$office] = $this->office('01'); $this->masterFunding(); $admin = $this->admin();
        $this->actingAs($admin);
        $row1 = [...$this->row('01', '123'), '0'];
        $row2 = [...$this->row('01', '124'), ''];
        $file = $this->workbook([$row1, $row2]);
        $data = ['financial_year_id' => $year, 'office_id' => $office, 'file' => $file];
        $this->post('/aip-activities/import/validate', $data)->assertOk()->assertInertia(fn ($page) => $page->where('result.rows.0.allocation', '0.00')->where('result.rows.1.allocation', null));
        $this->post('/aip-activities/import/save', $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('aip_allocations', 1);
        $id = DB::table('aip_allocations')->value('aip_activity_office_id');
        $this->assertDatabaseHas('aip_allocations', ['aip_activity_office_id' => $id, 'amount' => '0.00', 'revision' => 1]);
        $this->put('/aip-activity-offices/'.$id.'/allocation', ['amount' => '250.50', 'revision' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('aip_allocations', ['aip_activity_office_id' => $id, 'amount' => '250.50', 'revision' => 2]);
        $this->assertDatabaseCount('aip_allocation_events', 2);
        $this->put('/aip-activity-offices/'.$id.'/allocation', ['amount' => '300', 'revision' => 1])->assertSessionHasErrors('revision');
        DB::table('financial_years')->where('id', $year)->update(['is_closed' => true]);
        $this->put('/aip-activity-offices/'.$id.'/allocation', ['amount' => '300', 'revision' => 2])->assertSessionHasErrors('amount');
        $this->actingAs(User::factory()->create())->get('/aip-activity-offices/'.$id.'/allocation')->assertForbidden();
    }

    public function test_negative_allocation_blocks_import_without_writes(): void
    {
        $year = $this->year(); [$office] = $this->office('01'); $this->masterFunding(); $this->actingAs($this->admin());
        $file = $this->workbook([[...$this->row('01'), '-1']]);
        $data = ['financial_year_id' => $year, 'office_id' => $office, 'file' => $file];
        $this->post('/aip-activities/import/validate', $data)->assertOk();
        $this->post('/aip-activities/import/save', $data)->assertSessionHasErrors('file');
        $this->assertDatabaseCount('aip_activity_offices', 0);
        $this->assertDatabaseCount('aip_allocations', 0);
    }
}
