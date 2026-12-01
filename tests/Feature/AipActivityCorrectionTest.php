<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AipActivityCorrectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_correction_is_audited_and_rejects_stale_or_closed_year_updates(): void
    {
        $admin = User::factory()->create(); $admin->forceFill(['is_admin' => true])->save();
        $year = DB::table('financial_years')->insertGetId(['year' => 2032, 'start_date' => '2032-01-01', 'end_date' => '2032-12-31', 'is_closed' => false, 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('aip_activities')->insertGetId(['financial_year_id' => $year, 'activity_number' => '001', 'description' => 'Original', 'level' => null, 'location' => null, 'created_at' => now(), 'updated_at' => now()]);
        $payload = ['description' => 'Corrected', 'level' => 'Zonal', 'location' => 'School', 'original_description' => 'Original', 'original_level' => '', 'original_location' => ''];
        $this->actingAs($admin)->get('/aip-activities/'.$id.'/edit')->assertOk();
        $this->put('/aip-activities/'.$id, $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('aip_activities', ['id' => $id, 'financial_year_id' => $year, 'activity_number' => '001', 'description' => 'Corrected', 'level' => 'Zonal']);
        $event = DB::table('aip_activity_audit_events')->where('aip_activity_id', $id)->where('action', 'updated')->first();
        $this->assertEquals($admin->id, $event->actor_id);
        $this->assertSame('Original', json_decode($event->old_values, true)['description']);
        $this->assertSame('Corrected', json_decode($event->new_values, true)['description']);
        $this->put('/aip-activities/'.$id, $payload)->assertSessionHasErrors('description');
        $this->assertSame(1, DB::table('aip_activity_audit_events')->where('aip_activity_id', $id)->count());
        DB::table('financial_years')->where('id', $year)->update(['is_closed' => true]);
        $payload['original_description'] = 'Corrected'; $payload['original_level'] = 'Zonal'; $payload['original_location'] = 'School';
        $this->put('/aip-activities/'.$id, $payload)->assertSessionHasErrors('description');
        $this->assertSame(1, DB::table('aip_activity_audit_events')->where('aip_activity_id', $id)->count());
    }

    public function test_direct_urls_are_limited_to_authorised_administrators(): void
    {
        $year = DB::table('financial_years')->insertGetId(['year' => 2032, 'start_date' => '2032-01-01', 'end_date' => '2032-12-31', 'is_closed' => false, 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('aip_activities')->insertGetId(['financial_year_id' => $year, 'activity_number' => '001', 'description' => 'Original', 'created_at' => now(), 'updated_at' => now()]);
        $this->get('/aip-activities/'.$id.'/edit')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->put('/aip-activities/'.$id, [])->assertForbidden();
        $province = User::factory()->create();
        DB::table('user_access_assignments')->insert(['user_id' => $province->id, 'role' => 'provincial_admin', 'office_id' => null, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($province)->put('/aip-activities/'.$id, ['description' => 'Updated by province', 'original_description' => 'Original'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('aip_activities', ['id' => $id, 'description' => 'Updated by province']);
    }
}
