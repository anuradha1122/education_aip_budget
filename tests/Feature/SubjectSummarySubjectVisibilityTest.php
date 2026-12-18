<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SubjectSummarySubjectVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_director_sees_only_subjects_on_their_activity_assignments(): void
    {
        $user = User::factory()->create();

        $office = DB::table('offices')->insertGetId([
            'code' => 'OFF-A',
            'name' => 'Office A',
            'type' => 'zonal',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $designation = DB::table('designations')->insertGetId([
            'code' => 'DIR',
            'name' => 'Director',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $officer = DB::table('officers')->insertGetId([
            'office_id' => $office,
            'designation_id' => $designation,
            'name' => 'Director A',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('user_access_assignments')->insert([
            'user_id' => $user->id,
            'role' => 'subject_director',
            'office_id' => $office,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('user_officer_links')->insert([
            'user_id' => $user->id,
            'officer_id' => $officer,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $year = DB::table('financial_years')->insertGetId([
            'year' => 2027,
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'is_closed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $visibleSubject = $this->subject('SCI');
        $hiddenSubject = $this->subject('MATH');

        $activity = DB::table('aip_activities')->insertGetId([
            'financial_year_id' => $year,
            'activity_number' => '101',
            'description' => 'Science activity',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('aip_activity_offices')->insert([
            'aip_activity_id' => $activity,
            'office_id' => $office,
            'officer_id' => $officer,
            'subject_id' => $visibleSubject,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->get('/subject-summary')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('subject-summary/index')
                ->has('subjects', 1)
                ->where('subjects.0.id', $visibleSubject)
                ->where('subjects.0.code', 'SCI')
            );

        $this->get('/subject-summary?'.http_build_query([
            'subject_id' => $visibleSubject,
            'financial_year_id' => $year,
        ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.subject.id', $visibleSubject)
                ->where('report.totals.activity_count', 1)
            );

        $this->get('/subject-summary?'.http_build_query([
            'subject_id' => $hiddenSubject,
            'financial_year_id' => $year,
        ]))->assertNotFound();
    }

    private function subject(string $code): int
    {
        return DB::table('subjects')->insertGetId([
            'office_id' => null,
            'code' => $code,
            'name' => 'Subject '.$code,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}