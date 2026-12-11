<?php

namespace Tests\Feature;

use App\Services\OfficerSubjectAssignmentService;
use App\Services\SubjectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class GlobalSubjectTest extends TestCase
{
    use RefreshDatabase;

    private function createOfficer(
        string $officeCode,
        string $designationCode
    ): int {
        $office = DB::table('offices')->insertGetId([
            'code' => $officeCode,
            'name' => $officeCode,
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $designation = DB::table('designations')->insertGetId([
            'code' => $designationCode,
            'name' => 'Subject Director',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('officers')->insertGetId([
            'office_id' => $office,
            'designation_id' => $designation,
            'name' => 'Officer '.$officeCode,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_one_subject_can_be_assigned_to_officers_in_different_offices(): void
    {
        $subject = app(SubjectService::class)->create([
            'code' => ' SCI ',
            'name' => ' Science ',
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('subjects', [
            'id' => $subject->id,
            'code' => 'SCI',
            'name' => 'Science',
            'is_active' => true,
        ]);

        $officerOne = $this->createOfficer('ZONE-A', 'DIRECTOR-A');
        $officerTwo = $this->createOfficer('ZONE-B', 'DIRECTOR-B');

        $assignments = app(OfficerSubjectAssignmentService::class);

        $assignments->assign([
            'officer_id' => $officerOne,
            'subject_id' => $subject->id,
        ]);

        $assignments->assign([
            'officer_id' => $officerTwo,
            'subject_id' => $subject->id,
        ]);

        $this->assertDatabaseHas('officer_subject_assignments', [
            'officer_id' => $officerOne,
            'subject_id' => $subject->id,
            'ended_at' => null,
        ]);

        $this->assertDatabaseHas('officer_subject_assignments', [
            'officer_id' => $officerTwo,
            'subject_id' => $subject->id,
            'ended_at' => null,
        ]);

        $this->assertDatabaseCount('subjects', 1);
        $this->assertDatabaseCount('officer_subject_assignments', 2);
        $this->assertDatabaseCount(
            'officer_subject_assignment_audit_events',
            2
        );
    }

    public function test_subject_code_is_unique_across_the_system(): void
    {
        $service = app(SubjectService::class);

        $service->create([
            'code' => 'SCI',
            'name' => 'Science',
            'is_active' => true,
        ]);

        try {
            $service->create([
                'code' => ' sci ',
                'name' => 'Another subject',
                'is_active' => true,
            ]);

            $this->fail('Expected the duplicate subject code to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('code', $exception->errors());
        }

        $this->assertDatabaseCount('subjects', 1);
        $this->assertDatabaseCount('subject_audit_events', 1);
    }
}