<?php

namespace Tests\Feature;

use App\Models\AipActivity;
use App\Models\Designation;
use App\Models\Office;
use App\Models\Officer;
use App\Models\Subject;
use App\Services\AipActivityOfficeService;
use App\Services\OfficerSubjectAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class GlobalSubjectActivityOfficeTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_shared_subject_can_be_used_by_two_offices(): void
    {
        $activity = $this->activity();
        $designation = $this->designation();
        $officeA = $this->office('A');
        $officeB = $this->office('B');
        $officerA = $this->officer($officeA, $designation, 'A');
        $officerB = $this->officer($officeB, $designation, 'B');

        $subject = Subject::create([
            'code' => 'SHARED-01',
            'name' => 'Shared subject',
            'is_active' => true,
        ]);

        $assignmentService = app(OfficerSubjectAssignmentService::class);
        $activityOfficeService = app(AipActivityOfficeService::class);

        foreach ([
            [$officeA, $officerA],
            [$officeB, $officerB],
        ] as [$office, $officer]) {
            $assignmentService->assign([
                'officer_id' => $officer->id,
                'subject_id' => $subject->id,
            ]);

            $id = $activityOfficeService->create([
                'aip_activity_id' => $activity->id,
                'office_id' => $office->id,
                'officer_id' => $officer->id,
                'subject_id' => $subject->id,
            ]);

            $this->assertDatabaseHas('aip_activity_offices', [
                'id' => $id,
                'aip_activity_id' => $activity->id,
                'office_id' => $office->id,
                'officer_id' => $officer->id,
                'subject_id' => $subject->id,
            ]);
        }

        $this->assertDatabaseCount('aip_activity_offices', 2);
        $this->assertDatabaseCount('aip_activity_office_audit_events', 2);
    }

    public function test_officer_must_still_belong_to_selected_office(): void
    {
        $activity = $this->activity();
        $designation = $this->designation();
        $officeA = $this->office('A');
        $officeB = $this->office('B');
        $officer = $this->officer($officeB, $designation, 'B');

        $subject = Subject::create([
            'code' => 'SHARED-01',
            'name' => 'Shared subject',
            'is_active' => true,
        ]);

        app(OfficerSubjectAssignmentService::class)->assign([
            'officer_id' => $officer->id,
            'subject_id' => $subject->id,
        ]);

        try {
            app(AipActivityOfficeService::class)->create([
                'aip_activity_id' => $activity->id,
                'office_id' => $officeA->id,
                'officer_id' => $officer->id,
                'subject_id' => $subject->id,
            ]);

            $this->fail('An officer from another office must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('officer_id', $exception->errors());
        }

        $this->assertDatabaseCount('aip_activity_offices', 0);
        $this->assertDatabaseCount('aip_activity_office_audit_events', 0);
    }

    private function activity(): AipActivity
    {
        $year = DB::table('financial_years')->insertGetId([
            'year' => 2027,
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'is_closed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return AipActivity::create([
            'financial_year_id' => $year,
            'activity_number' => '123',
            'description' => 'Shared subject activity',
        ]);
    }

    private function designation(): Designation
    {
        return Designation::create([
            'code' => 'DES-01',
            'name' => 'Officer',
            'is_active' => true,
        ]);
    }

    private function office(string $code): Office
    {
        return Office::create([
            'code' => 'OFF-'.$code,
            'name' => 'Office '.$code,
            'type' => 'zonal',
            'is_active' => true,
        ]);
    }

    private function officer(
        Office $office,
        Designation $designation,
        string $name
    ): Officer {
        return Officer::create([
            'office_id' => $office->id,
            'designation_id' => $designation->id,
            'name' => 'Officer '.$name,
            'is_active' => true,
        ]);
    }
}