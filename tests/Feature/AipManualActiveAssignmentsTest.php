<?php

namespace Tests\Feature;

use App\Models\AipActivity;
use App\Services\AipActivityOfficeService;
use App\Services\AipActivityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AipManualActiveAssignmentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_inactive_office_officer_or_subject_cannot_be_assigned_and_existing_links_survive_deactivation(): void
    {
        $year = DB::table('financial_years')->insertGetId(['year' => 2031, 'start_date' => '2031-01-01', 'end_date' => '2031-12-31', 'is_closed' => false, 'created_at' => now(), 'updated_at' => now()]);
        $office = DB::table('offices')->insertGetId(['code' => 'ACTIVE-TEST', 'name' => 'Office', 'type' => 'zonal', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $designation = DB::table('designations')->insertGetId(['code' => 'ACTIVE-TEST', 'name' => 'Director', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $officer = DB::table('officers')->insertGetId(['office_id' => $office, 'designation_id' => $designation, 'name' => 'Officer', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $subject = DB::table('subjects')->insertGetId(['office_id' => $office, 'code' => 'ACTIVE-TEST', 'name' => 'Subject', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $activity = AipActivity::create(['financial_year_id' => $year, 'activity_number' => '101', 'description' => 'Programme']);
        DB::table('officer_subject_assignments')->insert(['officer_id' => $officer, 'subject_id' => $subject, 'active_marker' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $link = ['aip_activity_id' => $activity->id, 'office_id' => $office, 'officer_id' => $officer, 'subject_id' => $subject];
        $create = ['financial_year_id' => $year, 'activity_number' => '102', 'description' => 'Another programme', 'officer_id' => $officer, 'subject_id' => $subject];

        foreach ([['offices', $office, 'office_id', 'officer_id'], ['officers', $officer, 'officer_id', 'officer_id'], ['subjects', $subject, 'subject_id', 'subject_id']] as [$table, $id, $linkField, $createField]) {
            DB::table($table)->where('id', $id)->update(['is_active' => false]);
            foreach ([[AipActivityOfficeService::class, $link, $linkField], [AipActivityService::class, $create, $createField]] as [$service, $input, $field]) {
                try {
                    app($service)->create($input);
                    $this->fail('Inactive '.$table.' must be rejected.');
                } catch (ValidationException $e) {
                    $this->assertArrayHasKey($field, $e->errors());
                }
            }
            $this->assertDatabaseCount('aip_activity_offices', 0);
            $this->assertDatabaseCount('aip_activity_office_audit_events', 0);
            $this->assertDatabaseMissing('aip_activities', ['financial_year_id' => $year, 'activity_number' => '102']);
            DB::table($table)->where('id', $id)->update(['is_active' => true]);
        }
        $id = app(AipActivityOfficeService::class)->create($link);
        app(AipActivityService::class)->create($create);
        DB::table('offices')->where('id', $office)->update(['is_active' => false]);
        DB::table('officers')->where('id', $officer)->update(['is_active' => false]);
        DB::table('subjects')->where('id', $subject)->update(['is_active' => false]);
        $this->assertDatabaseHas('aip_activity_offices', ['id' => $id, 'office_id' => $office, 'officer_id' => $officer, 'subject_id' => $subject]);
        $this->assertDatabaseHas('aip_activities', ['financial_year_id' => $year, 'activity_number' => '102', 'officer_id' => $officer, 'subject_id' => $subject]);
    }
}
