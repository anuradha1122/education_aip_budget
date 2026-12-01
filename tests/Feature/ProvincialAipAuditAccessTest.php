<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProvincialAipAuditAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_system_and_provincial_administrators_can_view_activity_audit(): void
    {
        $this->get('/aip-activities/audit')->assertRedirect(route('login'));
        $regular = User::factory()->create();
        $this->actingAs($regular)->get('/aip-activities/audit')->assertForbidden();
        $office = DB::table('offices')->insertGetId(['code' => 'AUD', 'name' => 'Audit test office', 'type' => 'zonal', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $zonal = User::factory()->create();
        DB::table('user_access_assignments')->insert(['user_id' => $zonal->id, 'role' => 'zonal_admin', 'office_id' => $office, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($zonal)->get('/aip-activities/audit')->assertForbidden();
        $province = User::factory()->create();
        DB::table('user_access_assignments')->insert(['user_id' => $province->id, 'role' => 'provincial_admin', 'office_id' => null, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($province)->get('/aip-activities/audit')->assertOk();
        $system = User::factory()->create(); $system->forceFill(['is_admin' => true])->save();
        $this->actingAs($system)->get('/aip-activities/audit')->assertOk();
    }
}
