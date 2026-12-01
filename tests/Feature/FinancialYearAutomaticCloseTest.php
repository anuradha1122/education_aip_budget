<?php

namespace Tests\Feature;

use App\Models\FinancialYear;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FinancialYearAutomaticCloseTest extends TestCase
{
    use RefreshDatabase;

    public function test_year_closes_after_sri_lanka_end_date_even_with_draft_and_reopen_is_manual(): void
    {
        $year = FinancialYear::create(['year' => 2030, 'start_date' => '2030-01-01', 'end_date' => '2030-12-31', 'is_closed' => false]);
        $office = DB::table('offices')->insertGetId(['code' => 'AUTO', 'name' => 'Auto test', 'type' => 'zonal', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $activity = DB::table('aip_activities')->insertGetId(['financial_year_id' => $year->id, 'activity_number' => 'AUTO', 'description' => 'Test', 'created_at' => now(), 'updated_at' => now()]);
        $link = DB::table('aip_activity_offices')->insertGetId(['aip_activity_id' => $activity, 'office_id' => $office, 'created_at' => now(), 'updated_at' => now()]);
        $draft = DB::table('estimates')->insertGetId(['title' => 'Unfinished', 'aip_activity_office_id' => $link, 'draft_status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
        $this->travelTo(Carbon::parse('2030-12-31 18:29:59', 'UTC'));
        $this->artisan('financial-years:close-expired')->assertExitCode(0);
        $this->assertFalse((bool) $year->fresh()->is_closed);
        $this->travelTo(Carbon::parse('2030-12-31 18:30:00', 'UTC'));
        $this->artisan('financial-years:close-expired')->assertExitCode(0);
        $this->assertTrue((bool) $year->fresh()->is_closed);
        $this->assertDatabaseHas('estimates', ['id' => $draft, 'draft_status' => 'draft']);
        $this->assertDatabaseHas('financial_year_audit_events', ['financial_year_id' => $year->id, 'action' => 'auto_closed', 'actor_id' => null]);
        $this->artisan('financial-years:close-expired')->assertExitCode(0);
        $this->assertSame(1, DB::table('financial_year_audit_events')->where('financial_year_id', $year->id)->where('action', 'auto_closed')->count());
        $admin = User::factory()->create(); $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin)->patch('/financial-years/'.$year->id.'/reopen', ['reason' => 'Finish work'])->assertSessionHasNoErrors();
        $this->assertFalse((bool) $year->fresh()->is_closed);
        $this->artisan('financial-years:close-expired')->assertExitCode(0);
        $this->assertFalse((bool) $year->fresh()->is_closed);
        $this->patch('/financial-years/'.$year->id.'/close')->assertSessionHasErrors('close');
        DB::table('estimates')->where('id', $draft)->update(['draft_status' => 'approved']);
        $this->patch('/financial-years/'.$year->id.'/close')->assertSessionHasNoErrors();
        $this->assertTrue((bool) $year->fresh()->is_closed);
    }
}
