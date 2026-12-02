<?php

namespace Tests\Feature;

use App\Models\AipActivity;
use App\Models\Fund;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AipFundingActiveReferencesTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_entry_rejects_inactive_references_and_keeps_historical_entries(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $year = DB::table('financial_years')->insertGetId(['year' => 2031, 'start_date' => '2031-01-01', 'end_date' => '2031-12-31', 'is_closed' => false, 'created_at' => now(), 'updated_at' => now()]);
        $activity = AipActivity::create(['financial_year_id' => $year, 'activity_number' => '101', 'description' => 'Programme']);
        $vote = Vote::create(['code' => 'V1', 'description' => 'Vote', 'is_active' => true]);
        $fund = Fund::create(['code' => 'F1', 'name' => 'Fund', 'is_active' => true]);
        $inactiveVote = Vote::create(['code' => 'V2', 'description' => 'Inactive vote', 'is_active' => false]);
        $inactiveFund = Fund::create(['code' => 'F2', 'name' => 'Inactive fund', 'is_active' => false]);
        $url = '/aip-funding-entries';

        $this->actingAs($admin)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('aip-funding-entries/index')
            ->has('votes', 1)->where('votes.0.id', $vote->id)
            ->has('funds', 1)->where('funds.0.id', $fund->id));
        $this->post($url, ['aip_activity_id' => $activity->id, 'vote_id' => $inactiveVote->id, 'fund_id' => $fund->id])->assertSessionHasErrors('vote_id');
        $this->post($url, ['aip_activity_id' => $activity->id, 'vote_id' => $vote->id, 'fund_id' => $inactiveFund->id])->assertSessionHasErrors('fund_id');
        $this->assertDatabaseCount('aip_activity_funding_entries', 0);
        $this->assertDatabaseCount('aip_funding_entry_audit_events', 0);
        $this->post($url, ['aip_activity_id' => $activity->id, 'vote_id' => $vote->id, 'fund_id' => $fund->id])->assertSessionHasNoErrors();
        DB::table('votes')->where('id', $vote->id)->update(['is_active' => false]);
        DB::table('funds')->where('id', $fund->id)->update(['is_active' => false]);
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('votes', 0)->has('funds', 0)->has('entries.data', 1)
            ->where('entries.data.0.vote_code', 'V1')->where('entries.data.0.fund_code', 'F1')
            ->where('entries.data.0.vote_is_active', 0)->where('entries.data.0.fund_is_active', 0));
        $this->assertDatabaseHas('aip_activity_funding_entries', ['aip_activity_id' => $activity->id, 'vote_id' => $vote->id, 'fund_id' => $fund->id]);
    }
}
