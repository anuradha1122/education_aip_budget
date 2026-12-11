<?php

namespace Tests\Feature;

use App\Models\Designation;
use App\Models\Office;
use App\Models\Officer;
use App\Models\Subject;
use App\Services\AipActivityService;
use App\Services\OfficerSubjectAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class GlobalSubjectActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_can_use_a_shared_subject_assigned_to_the_officer(): void
    {
        [$year, $officer, $subject] = $this->fixtures();

        app(OfficerSubjectAssignmentService::class)->assign([
            'officer_id' => $officer->id,
            'subject_id' => $subject->id,
        ]);

        $activity = app(AipActivityService::class)->create([
            'financial_year_id' => $year,
            'activity_number' => '123',
            'description' => 'Shared subject activity',
            'officer_id' => $officer->id,
            'subject_id' => $subject->id,
        ]);

        $this->assertDatabaseHas('aip_activities', [
            'id' => $activity->id,
            'financial_year_id' => $year,
            'officer_id' => $officer->id,
            'subject_id' => $subject->id,
        ]);

        $this->assertDatabaseHas('aip_activity_audit_events', [
            'aip_activity_id' => $activity->id,
            'action' => 'created',
        ]);
    }

    public function test_activity_rejects_a_subject_not_assigned_to_the_officer(): void
    {
        [$year, $officer, $subject] = $this->fixtures();

        try {
            app(AipActivityService::class)->create([
                'financial_year_id' => $year,
                'activity_number' => '123',
                'description' => 'Shared subject activity',
                'officer_id' => $officer->id,
                'subject_id' => $subject->id,
            ]);

            $this->fail('An unassigned subject must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('subject_id', $exception->errors());
        }

        $this->assertDatabaseCount('aip_activities', 0);
        $this->assertDatabaseCount('aip_activity_audit_events', 0);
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

        $office = Office::create([
            'code' => 'OFF-A',
            'name' => 'Office A',
            'type' => 'zonal',
            'is_active' => true,
        ]);

        $designation = Designation::create([
            'code' => 'DES-01',
            'name' => 'Officer',
            'is_active' => true,
        ]);

        $officer = Officer::create([
            'office_id' => $office->id,
            'designation_id' => $designation->id,
            'name' => 'Officer A',
            'is_active' => true,
        ]);

        $subject = Subject::create([
            'code' => 'SHARED-01',
            'name' => 'Shared subject',
            'is_active' => true,
        ]);

        return [$year, $officer, $subject];
    }
}