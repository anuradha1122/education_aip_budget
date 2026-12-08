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
        $this->put('/aip-activity-offices/'.$id.'/allocation', ['amount' => '250.50', 'revision' => 1, 'reason' => 'Revised allocation'])->assertSessionHasNoErrors();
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
    public function test_allocation_edit_permissions_and_rejected_updates_preserve_history(): void
    {
        $year = $this->year(); [$office] = $this->office('01');
        $activity = DB::table('aip_activities')->insertGetId(['financial_year_id' => $year, 'activity_number' => '123', 'description' => 'Science seminar', 'created_at' => now(), 'updated_at' => now()]);
        $link = DB::table('aip_activity_offices')->insertGetId(['aip_activity_id' => $activity, 'office_id' => $office, 'created_at' => now(), 'updated_at' => now()]);
        $url = '/aip-activity-offices/'.$link.'/allocation';
        $province = User::factory()->create();
        DB::table('user_access_assignments')->insert(['user_id' => $province->id, 'role' => 'provincial_admin', 'office_id' => null, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($province)->get($url)->assertOk();
        $this->put($url, ['amount' => '100.00', 'revision' => 0])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('aip_allocations', ['aip_activity_office_id' => $link, 'amount' => '100.00', 'revision' => 1]);
        $this->assertDatabaseHas('aip_allocation_events', ['aip_activity_office_id' => $link, 'actor_id' => $province->id, 'revision' => 1]);
        $zonal = User::factory()->create();
        DB::table('user_access_assignments')->insert(['user_id' => $zonal->id, 'role' => 'zonal_admin', 'office_id' => $office, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($zonal)->get($url)->assertForbidden();
        $this->put($url, ['amount' => '200', 'revision' => 1])->assertForbidden();
        $this->actingAs(User::factory()->create())->put($url, ['amount' => '200', 'revision' => 1])->assertForbidden();
        $this->assertDatabaseHas('aip_allocations', ['aip_activity_office_id' => $link, 'amount' => '100.00', 'revision' => 1]);
        $this->assertDatabaseCount('aip_allocation_events', 1);
        $admin = $this->admin();
        $this->actingAs($admin)->put($url, ['amount' => '100.00', 'revision' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('aip_allocation_events', 1);
        $this->put($url, ['amount' => '120.50', 'revision' => 1, 'reason' => 'Updated allocation'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('aip_allocation_events', ['aip_activity_office_id' => $link, 'actor_id' => $admin->id, 'revision' => 2]);
    }

    public function test_transfer_updates_both_sides_and_rejects_insufficient_funds(): void
    {
        $year = $this->year(); [$office] = $this->office('01'); $this->masterFunding(); $admin = $this->admin();
        $links = [];
        foreach (['101', '102'] as $number) {
            $activity = DB::table('aip_activities')->insertGetId(['financial_year_id' => $year, 'activity_number' => $number, 'description' => 'Workshop', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('aip_activity_funding_entries')->insert(['aip_activity_id' => $activity, 'vote_id' => DB::table('votes')->value('id'), 'fund_id' => DB::table('funds')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
            $links[] = DB::table('aip_activity_offices')->insertGetId(['aip_activity_id' => $activity, 'office_id' => $office, 'created_at' => now(), 'updated_at' => now()]);
        }
        app(\App\Services\AipAllocationService::class)->save($links[0], '100.00', $admin, 0);
        $service = app(\App\Services\AipAllocationTransferService::class);
        $service->transfer($links[0], $links[1], '25.50', 'Reallocation', 1, 0, $admin);
        $this->assertDatabaseHas('aip_allocations', ['aip_activity_office_id' => $links[0], 'amount' => '74.50', 'revision' => 2]);
        $this->assertDatabaseHas('aip_allocations', ['aip_activity_office_id' => $links[1], 'amount' => '25.50', 'revision' => 1]);
        $this->assertDatabaseHas('aip_allocation_transfers', ['source_link_id' => $links[0], 'destination_link_id' => $links[1], 'amount' => '25.50', 'actor_id' => $admin->id]);
        try {
            $service->transfer($links[0], $links[1], '75.00', 'Too much', 2, 1, $admin);
            $this->fail('An insufficient source must be rejected.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }
        $this->assertDatabaseCount('aip_allocation_transfers', 1);
        $this->assertDatabaseHas('aip_allocations', ['aip_activity_office_id' => $links[0], 'amount' => '74.50', 'revision' => 2]);
    }

    public function test_transfer_rejects_invalid_conditions_without_changing_allocations(): void
    {
        $year = $this->year(); [$office] = $this->office('01'); $this->masterFunding(); $admin = $this->admin();
        $vote = DB::table('votes')->value('id'); $fund = DB::table('funds')->value('id');
        $otherVote = DB::table('votes')->insertGetId(['code' => 'V2', 'description' => 'Other vote', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $otherFund = DB::table('funds')->insertGetId(['code' => 'F2', 'name' => 'Other fund', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $otherYear = DB::table('financial_years')->insertGetId(['year' => 2028, 'start_date' => '2028-01-01', 'end_date' => '2028-12-31', 'is_closed' => false, 'created_at' => now(), 'updated_at' => now()]);
        $links = []; $activities = [];
        foreach (['101', '102'] as $number) {
            $activity = DB::table('aip_activities')->insertGetId(['financial_year_id' => $year, 'activity_number' => $number, 'description' => 'Workshop', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('aip_activity_funding_entries')->insert(['aip_activity_id' => $activity, 'vote_id' => $vote, 'fund_id' => $fund, 'created_at' => now(), 'updated_at' => now()]);
            $activities[] = $activity;
            $links[] = DB::table('aip_activity_offices')->insertGetId(['aip_activity_id' => $activity, 'office_id' => $office, 'created_at' => now(), 'updated_at' => now()]);
        }
        $service = app(\App\Services\AipAllocationTransferService::class);
        $reject = function (string $key, int $sourceRevision = 0, int $destinationRevision = 0, string $amount = '10.00') use ($service, $links, $admin) {
            try {
                $service->transfer($links[0], $links[1], $amount, 'Reason', $sourceRevision, $destinationRevision, $admin);
                $this->fail('Transfer should have been rejected: '.$key);
            } catch (\Illuminate\Validation\ValidationException $exception) {
                $this->assertArrayHasKey($key, $exception->errors());
            }
        };
        $reject('amount'); // Source not entered.
        app(\App\Services\AipAllocationService::class)->save($links[0], '100.00', $admin, 0);
        $reject('revision');
        $reject('amount', 1, 0, '0.00');
        DB::table('aip_activities')->where('id', $activities[1])->update(['financial_year_id' => $otherYear]);
        $reject('destination', 1);
        DB::table('aip_activities')->where('id', $activities[1])->update(['financial_year_id' => $year]);
        DB::table('aip_activity_funding_entries')->where('aip_activity_id', $activities[1])->update(['vote_id' => $otherVote]);
        $reject('destination', 1);
        DB::table('aip_activity_funding_entries')->where('aip_activity_id', $activities[1])->update(['vote_id' => $vote, 'fund_id' => $otherFund]);
        $reject('destination', 1);
        DB::table('aip_activity_funding_entries')->where('aip_activity_id', $activities[1])->update(['fund_id' => $fund]);
        DB::table('financial_years')->where('id', $year)->update(['is_closed' => true]);
        $reject('destination', 1);
        DB::table('financial_years')->where('id', $year)->update(['is_closed' => false]);
        try {
            $service->transfer($links[0], $links[1], '10.00', 'Reason', 1, 0, User::factory()->create());
            $this->fail('Unauthorised user must be rejected.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertDatabaseCount('aip_allocation_transfers', 0);
        $this->assertDatabaseCount('aip_allocation_events', 1);
        $this->assertDatabaseHas('aip_allocations', ['aip_activity_office_id' => $links[0], 'amount' => '100.00', 'revision' => 1]);
        $this->assertDatabaseMissing('aip_allocations', ['aip_activity_office_id' => $links[1]]);
    }

    public function test_transfer_page_and_route_require_administrator(): void
    {
        $url = '/aip-allocation-transfers';
        $this->get($url)->assertRedirect();
        $user = User::factory()->create();
        $this->actingAs($user)->get($url)->assertForbidden();
        $this->post($url, [])->assertForbidden();
        $admin = $this->admin();
        $this->actingAs($admin)->get($url)->assertOk()->assertInertia(fn ($page) => $page->component('aip-allocation-transfers/index')->has('links')->has('transfers.data'));
    }

    public function test_provincial_admin_can_transfer_through_route_and_history_is_preserved(): void
    {
        $year = $this->year(); [$office] = $this->office('01'); $this->masterFunding();
        $province = User::factory()->create();
        DB::table('user_access_assignments')->insert(['user_id' => $province->id, 'role' => 'provincial_admin', 'office_id' => null, 'created_at' => now(), 'updated_at' => now()]);
        $links = [];
        foreach (['201', '202'] as $number) {
            $activity = DB::table('aip_activities')->insertGetId(['financial_year_id' => $year, 'activity_number' => $number, 'description' => 'Workshop', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('aip_activity_funding_entries')->insert(['aip_activity_id' => $activity, 'vote_id' => DB::table('votes')->value('id'), 'fund_id' => DB::table('funds')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
            $links[] = DB::table('aip_activity_offices')->insertGetId(['aip_activity_id' => $activity, 'office_id' => $office, 'created_at' => now(), 'updated_at' => now()]);
        }
        app(\App\Services\AipAllocationService::class)->save($links[0], '100.00', $province, 0);
        $payload = ['source_id' => $links[0], 'destination_id' => $links[1], 'amount' => '30.50', 'reason' => 'Programme needs', 'source_revision' => 1, 'destination_revision' => 0];
        $this->actingAs($province)->post('/aip-allocation-transfers', $payload)->assertRedirect('/aip-allocation-transfers')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('aip_allocations', ['aip_activity_office_id' => $links[0], 'amount' => '69.50', 'revision' => 2]);
        $this->assertDatabaseHas('aip_allocations', ['aip_activity_office_id' => $links[1], 'amount' => '30.50', 'revision' => 1]);
        $this->assertDatabaseHas('aip_allocation_events', ['aip_activity_office_id' => $links[0], 'actor_id' => $province->id, 'revision' => 2]);
        $this->assertDatabaseHas('aip_allocation_events', ['aip_activity_office_id' => $links[1], 'actor_id' => $province->id, 'revision' => 1]);
        $this->get('/aip-allocation-transfers')->assertOk()->assertInertia(fn ($page) => $page->has('transfers.data', 1)->where('transfers.data.0.reason', 'Programme needs')->where('transfers.data.0.source_activity', '201')->where('transfers.data.0.destination_activity', '202'));
        $response = $this->get('/aip-allocation-transfers/export?search=needs')->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'transfer-xlsx-');
        try {
            file_put_contents($path, $response->streamedContent());
            $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
            $sheet = $book->getActiveSheet();
            $this->assertSame('Source activity', $sheet->getCell('C1')->getValue());
            $this->assertSame('201', $sheet->getCell('C2')->getValue());
            $this->assertSame('Programme needs', $sheet->getCell('G2')->getValue());
            $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $sheet->getCell('G2')->getDataType());
            $book->disconnectWorksheets();
        } finally { @unlink($path); }
        $this->actingAs(User::factory()->create())->get('/aip-allocation-transfers/export')->assertForbidden();
        $this->actingAs($province);
        $this->get('/aip-allocation-transfers?search=201')->assertOk()->assertInertia(fn ($page) => $page->where('search', '201')->has('transfers.data', 1));
        $this->get('/aip-allocation-transfers?search=needs')->assertOk()->assertInertia(fn ($page) => $page->has('transfers.data', 1));
        $this->get('/aip-allocation-transfers?search=unmatched')->assertOk()->assertInertia(fn ($page) => $page->has('transfers.data', 0));
        $this->post('/aip-allocation-transfers', $payload)->assertSessionHasErrors('revision');
        $this->assertDatabaseCount('aip_allocation_transfers', 1);
        $this->assertDatabaseHas('aip_allocations', ['aip_activity_office_id' => $links[0], 'amount' => '69.50', 'revision' => 2]);
    }

    public function test_existing_allocation_change_requires_reason_and_records_it(): void
    {
        $year = $this->year(); [$office] = $this->office('01'); $admin = $this->admin();
        $activity = DB::table('aip_activities')->insertGetId(['financial_year_id' => $year, 'activity_number' => '999', 'description' => 'Activity', 'created_at' => now(), 'updated_at' => now()]);
        $link = DB::table('aip_activity_offices')->insertGetId(['aip_activity_id' => $activity, 'office_id' => $office, 'created_at' => now(), 'updated_at' => now()]);
        $url = '/aip-activity-offices/'.$link.'/allocation';
        $this->actingAs($admin)->put($url, ['amount' => '0', 'revision' => 0])->assertSessionHasNoErrors();
        $this->put($url, ['amount' => '20', 'revision' => 1])->assertSessionHasErrors('reason');
        $this->assertDatabaseHas('aip_allocations', ['aip_activity_office_id' => $link, 'amount' => '0.00', 'revision' => 1]);
        $this->assertDatabaseCount('aip_allocation_events', 1);
        $this->put($url, ['amount' => '20', 'revision' => 1, 'reason' => 'Additional allocation'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('aip_allocation_events', ['aip_activity_office_id' => $link, 'revision' => 2, 'reason' => 'Additional allocation']);
    }

}
