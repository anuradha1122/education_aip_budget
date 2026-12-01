<?php

namespace Tests\Feature;

use App\Models\FinancialYear;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FinancialYearUnfinishedEstimateCloseTest extends TestCase
{
    use RefreshDatabase;

    public function test_unfinished_estimates_block_only_their_own_year(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $year = FinancialYear::create(['year' => 2030, 'start_date' => '2030-01-01', 'end_date' => '2030-12-31', 'is_closed' => false]);
        $other = FinancialYear::create(['year' => 2031, 'start_date' => '2031-01-01', 'end_date' => '2031-12-31', 'is_closed' => false]);
        $office = DB::table('offices')->insertGetId(['code' => 'BLOCK', 'name' => 'Block test', 'type' => 'zonal', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $activity = DB::table('aip_activities')->insertGetId(['financial_year_id' => $year->id, 'activity_number' => 'BLOCK', 'description' => 'Test', 'created_at' => now(), 'updated_at' => now()]);
        $link = DB::table('aip_activity_offices')->insertGetId(['aip_activity_id' => $activity, 'office_id' => $office, 'created_at' => now(), 'updated_at' => now()]);
        $estimate = DB::table('estimates')->insertGetId(['title' => 'Test estimate', 'aip_activity_office_id' => $link, 'draft_status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($admin);
        $url = '/financial-years/'.$year->id.'/close';
        $this->patch($url)->assertSessionHasErrors('close');
        $this->assertFalse((bool) $year->fresh()->is_closed);
        $this->assertDatabaseMissing('financial_year_audit_events', ['financial_year_id' => $year->id, 'action' => 'closed']);
        DB::table('estimates')->where('id', $estimate)->update(['draft_status' => 'submitted']);
        $this->patch($url)->assertSessionHasErrors('close');
        $this->assertFalse((bool) $year->fresh()->is_closed);
        $this->patch('/financial-years/'.$other->id.'/close')->assertSessionHasNoErrors();
        $this->assertTrue((bool) $other->fresh()->is_closed);
        DB::table('estimates')->where('id', $estimate)->update(['draft_status' => 'approved']);
        $this->patch($url)->assertSessionHasNoErrors();
        $this->assertTrue((bool) $year->fresh()->is_closed);
        $this->assertDatabaseHas('financial_year_audit_events', ['financial_year_id' => $year->id, 'action' => 'closed', 'actor_id' => $admin->id]);
    }
}
