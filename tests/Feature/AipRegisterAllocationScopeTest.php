<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AipRegisterAllocationScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_shows_allocation_only_for_visible_office_assignments_and_distinguishes_zero_and_missing(): void
    {
        $year = DB::table('financial_years')->insertGetId(['year' => 2033, 'start_date' => '2033-01-01', 'end_date' => '2033-12-31', 'is_closed' => false, 'created_at' => now(), 'updated_at' => now()]);
        $officeA = DB::table('offices')->insertGetId(['code' => 'ALLOC-A', 'name' => 'Office A', 'type' => 'zonal', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $officeB = DB::table('offices')->insertGetId(['code' => 'ALLOC-B', 'name' => 'Office B', 'type' => 'zonal', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $designation = DB::table('designations')->insertGetId(['code' => 'ALLOC-D', 'name' => 'Director', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $officer = DB::table('officers')->insertGetId(['office_id' => $officeA, 'designation_id' => $designation, 'name' => 'Director', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $activity = DB::table('aip_activities')->insertGetId(['financial_year_id' => $year, 'activity_number' => '311', 'description' => 'Activity', 'created_at' => now(), 'updated_at' => now()]);
        $linkA = DB::table('aip_activity_offices')->insertGetId(['aip_activity_id' => $activity, 'office_id' => $officeA, 'officer_id' => $officer, 'created_at' => now(), 'updated_at' => now()]);
        $linkB = DB::table('aip_activity_offices')->insertGetId(['aip_activity_id' => $activity, 'office_id' => $officeB, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('aip_allocations')->insert(['aip_activity_office_id' => $linkA, 'amount' => '0.00', 'revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $director = User::factory()->create();
        DB::table('user_access_assignments')->insert(['user_id' => $director->id, 'role' => 'subject_director', 'office_id' => $officeA, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_officer_links')->insert(['user_id' => $director->id, 'officer_id' => $officer, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($director)->get('/aip-activities')->assertOk()->assertInertia(fn (Assert $p) => $p->where('canSelectOffice', false)->where('selectedOffice.id', $officeA)->has('activities.data', 1)->has('activities.data.0.office_assignments', 1)->where('activities.data.0.office_assignments.0.id', $linkA)->where('activities.data.0.office_assignments.0.allocation_amount', fn ($v) => $v !== null && (float) $v === 0.0));
        $admin = User::factory()->create(); $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin)->get('/aip-activities')->assertOk()->assertInertia(fn (Assert $p) => $p->where('canSelectOffice', true)->has('activities.data.0.office_assignments', 2)->where('activities.data.0.office_assignments.1.id', $linkB)->where('activities.data.0.office_assignments.1.allocation_amount', null));
        $this->actingAs($admin)->get('/aip-activities?office_id='.$officeB)->assertOk()->assertInertia(fn (Assert $p) => $p->has('activities.data', 1)->has('activities.data.0.office_assignments', 1)->where('activities.data.0.office_assignments.0.id', $linkB));
        $this->actingAs($director)->get('/aip-activities?office_id='.$officeB)->assertForbidden();
        $this->actingAs($director)->get('/aip-activities?office_id='.$officeA)->assertOk()->assertInertia(fn (Assert $p) => $p->has('offices', 1)->where('offices.0.id', $officeA)->has('activities.data.0.office_assignments', 1));
        $zonal = User::factory()->create();
        DB::table('user_access_assignments')->insert(['user_id' => $zonal->id, 'role' => 'zonal_admin', 'office_id' => $officeA, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($zonal)->get('/aip-activities')->assertOk()->assertInertia(fn (Assert $p) => $p->where('canSelectOffice', false)->where('selectedOffice.id', $officeA)->has('activities.data', 1)->has('activities.data.0.office_assignments', 1));
        $this->actingAs($zonal)->get('/aip-activities?office_id='.$officeB)->assertForbidden();
        $oldYear = DB::table('financial_years')->insertGetId(['year' => 2032, 'start_date' => '2032-01-01', 'end_date' => '2032-12-31', 'is_closed' => true, 'created_at' => now(), 'updated_at' => now()]);
        $oldActivity = DB::table('aip_activities')->insertGetId(['financial_year_id' => $oldYear, 'activity_number' => '312', 'description' => 'Previous activity', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('aip_activity_offices')->insert(['aip_activity_id' => $oldActivity, 'office_id' => $officeA, 'officer_id' => $officer, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($director)->get('/aip-activities?year_id='.$oldYear)->assertOk()->assertInertia(fn (Assert $p) => $p->where('selectedYearId', $oldYear)->has('activities.data', 1)->where('activities.data.0.id', $oldActivity));
        $this->actingAs($director)->get('/aip-activities?year_id='.$year)->assertOk()->assertInertia(fn (Assert $p) => $p->has('activities.data', 1)->where('activities.data.0.id', $activity));
        $this->actingAs($director)->get('/aip-activities?office_id='.$officeB.'&year_id='.$oldYear)->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/aip-activities')->assertForbidden();
    }
}
