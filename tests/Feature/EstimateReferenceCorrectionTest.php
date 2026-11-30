<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\EstimateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EstimateReferenceCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(string $code): array
    {
        $year = DB::table('financial_years')->where('year', 2027)->value('id') ?? DB::table('financial_years')->insertGetId(['year' => 2027, 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'is_closed' => false, 'created_at' => now(), 'updated_at' => now()]);
        $office = DB::table('offices')->insertGetId(['code' => $code, 'name' => $code, 'type' => 'zonal', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $activity = DB::table('aip_activities')->insertGetId(['financial_year_id' => $year, 'activity_number' => $code, 'description' => 'Activity', 'created_at' => now(), 'updated_at' => now()]);
        $link = DB::table('aip_activity_offices')->insertGetId(['aip_activity_id' => $activity, 'office_id' => $office, 'created_at' => now(), 'updated_at' => now()]);
        $estimate = app(EstimateService::class)->create(['aip_activity_office_id' => $link, 'title' => 'Estimate', 'items' => [['description' => 'Item', 'rate_in_cents' => 100, 'units' => 1, 'people' => 1]]]);
        return [$office, $year, $link, $estimate];
    }

    public function test_system_admin_corrects_sequence_with_reason_audit_and_monotonic_counter(): void
    {
        [$office, $year, $link, $estimate] = $this->fixture('ONE');
        $admin = User::factory()->create(); $admin->forceFill(['is_admin' => true])->save();
        DB::table('financial_years')->where('id', $year)->update(['is_closed' => true]);
        $this->actingAs($admin)->put('/estimate-references/'.$estimate['id'], ['current_reference' => $estimate['reference'], 'sequence' => 5, 'reason' => 'Correction'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('estimates', ['id' => $estimate['id'], 'reference' => '2027/ONE/EST/0005']);
        $this->assertDatabaseHas('estimate_reference_corrections', ['estimate_id' => $estimate['id'], 'actor_id' => $admin->id, 'old_reference' => $estimate['reference'], 'new_reference' => '2027/ONE/EST/0005', 'reason' => 'Correction']);
        DB::table('financial_years')->where('id', $year)->update(['is_closed' => false]);
        $next = app(EstimateService::class)->create(['aip_activity_office_id' => $link, 'title' => 'Next', 'items' => [['description' => 'Item', 'rate_in_cents' => 100, 'units' => 1, 'people' => 1]]]);
        $this->assertSame('2027/ONE/EST/0006', $next['reference']);
        $this->put('/estimate-references/'.$estimate['id'], ['current_reference' => $estimate['reference'], 'sequence' => 7, 'reason' => 'Stale'])->assertSessionHasErrors('current_reference');
    }

    public function test_zonal_scope_and_invalid_requests_are_enforced(): void
    {
        [$one, , , $a] = $this->fixture('ONE'); [$two, , , $b] = $this->fixture('TWO');
        $zonal = User::factory()->create();
        DB::table('user_access_assignments')->insert(['user_id' => $zonal->id, 'role' => 'zonal_admin', 'office_id' => $one, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($zonal)->get('/estimate-references')->assertOk()->assertInertia(fn ($p) => $p->has('estimates.data', 1));
        $this->put('/estimate-references/'.$b['id'], ['current_reference' => $b['reference'], 'sequence' => 8, 'reason' => 'Outside'])->assertForbidden();
        $this->put('/estimate-references/'.$a['id'], ['current_reference' => $a['reference'], 'sequence' => 8, 'reason' => ''])->assertSessionHasErrors('reason');
        $this->assertDatabaseCount('estimate_reference_corrections', 0);
        $this->actingAs(User::factory()->create())->get('/estimate-references')->assertForbidden();
    }
    public function test_history_is_scoped_and_shows_the_recorded_actor_and_reason(): void
    {
        [$one, , , $a] = $this->fixture('ONE'); [$two, , , $b] = $this->fixture('TWO');
        $actor = User::factory()->create(['name' => 'Test Administrator']);
        foreach ([$a, $b] as $item) {
            DB::table('estimate_reference_corrections')->insert([
                'estimate_id' => $item['id'], 'actor_id' => $actor->id,
                'old_reference' => $item['reference'], 'new_reference' => $item['reference'].'-new',
                'reason' => 'Recorded reason', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $zonal = User::factory()->create();
        DB::table('user_access_assignments')->insert(['user_id' => $zonal->id, 'role' => 'zonal_admin', 'office_id' => $one, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($zonal)->get('/estimate-references/history')->assertOk()->assertInertia(fn ($p) => $p
            ->component('estimate-references/history')->has('events.data', 1)
            ->where('events.data.0.old_reference', $a['reference'])->where('events.data.0.actor_name', 'Test Administrator')
            ->where('events.data.0.reason', 'Recorded reason'));
        $admin = User::factory()->create(); $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin)->get('/estimate-references/history')->assertOk()->assertInertia(fn ($p) => $p->has('events.data', 2));
        $this->actingAs(User::factory()->create())->get('/estimate-references/history')->assertForbidden();
        $this->get('/estimate-references/history?office_id='.$two)->assertForbidden();
        auth()->logout();
        $this->get('/estimate-references/history')->assertRedirect(route('login'));
    }

}
