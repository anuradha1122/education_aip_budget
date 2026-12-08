<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AipRegisterSearchAndCreateTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_page_and_search_respect_office_scope(): void
    {
        $year = DB::table('financial_years')->insertGetId(['year' => 2031, 'start_date' => '2031-01-01', 'end_date' => '2031-12-31', 'is_closed' => false, 'created_at' => now(), 'updated_at' => now()]);
        $admin = User::factory()->create(); $admin->forceFill(['is_admin' => true])->save();
        $officeA = DB::table('offices')->insertGetId(['code' => 'SEARCH-A', 'name' => 'Dehiowita Zone', 'type' => 'zonal', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $officeB = DB::table('offices')->insertGetId(['code' => 'SEARCH-B', 'name' => 'Other Zone', 'type' => 'zonal', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $subjectA = DB::table('subjects')->insertGetId(['code' => 'SCI-A', 'name' => 'Science', 'office_id' => $officeA, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $subjectB = DB::table('subjects')->insertGetId(['code' => 'MATH-B', 'name' => 'Mathematics', 'office_id' => $officeB, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $activity = DB::table('aip_activities')->insertGetId(['financial_year_id' => $year, 'activity_number' => '987', 'description' => 'Programme', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([[$officeA, $subjectA], [$officeB, $subjectB]] as [$office, $subject]) DB::table('aip_activity_offices')->insert(['aip_activity_id' => $activity, 'office_id' => $office, 'subject_id' => $subject, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($admin)->get('/aip-activities/create')->assertOk()->assertInertia(fn (Assert $p) => $p->component('aip-activities/create'));
        foreach (['Dehiowita', 'Science', '2031', '987', 'Programme'] as $term) $this->get('/aip-activities?search='.$term)->assertOk()->assertInertia(fn (Assert $p) => $p->has('activities.data', 1));
        $zonal = User::factory()->create();
        DB::table('user_access_assignments')->insert(['user_id' => $zonal->id, 'role' => 'zonal_admin', 'office_id' => $officeA, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($zonal)->get('/aip-activities/create')->assertForbidden();
        $this->get('/aip-activities?search=Science')->assertOk()->assertInertia(fn (Assert $p) => $p->has('activities.data', 1));
        $this->get('/aip-activities?search=Mathematics')->assertOk()->assertInertia(fn (Assert $p) => $p->has('activities.data', 0));
        $this->get('/aip-activities?search=Other')->assertOk()->assertInertia(fn (Assert $p) => $p->has('activities.data', 0));
    }
}
