<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OfficeEstimateTemplateTest extends TestCase
{
    use RefreshDatabase;

    private function office(string $code): int
    {
        return DB::table('offices')->insertGetId(['code' => $code, 'name' => $code, 'type' => 'zonal', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function scopedUser(int $office, string $role): User
    {
        $user = User::factory()->create();
        DB::table('user_access_assignments')->insert(['user_id' => $user->id, 'role' => $role, 'office_id' => $role === 'provincial_admin' ? null : $office, 'created_at' => now(), 'updated_at' => now()]);
        if ($role === 'subject_director') {
            $designation = DB::table('designations')->insertGetId(['code' => 'D'.$office, 'name' => 'Director', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            $officer = DB::table('officers')->insertGetId(['office_id' => $office, 'designation_id' => $designation, 'name' => 'Director', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('user_officer_links')->insert(['user_id' => $user->id, 'officer_id' => $officer, 'created_at' => now(), 'updated_at' => now()]);
        }
        return $user;
    }

    private function input(int $revision = 0): array
    {
        return ['revision' => $revision, 'template' => ['circular_number' => 'C1', 'circular_paragraph' => 'Circular', 'sections' => [['title' => 'Section', 'rows' => [['description' => 'Full description', 'mode' => 'calculated', 'rate' => '500', 'quantity' => '', 'people' => '', 'manual' => '']]]]]];
    }

    public function test_office_roles_cannot_modify_another_office_and_updates_are_audited(): void
    {
        $one = $this->office('ONE'); $two = $this->office('TWO');
        $director = $this->scopedUser($one, 'subject_director');
        $this->actingAs($director)->get('/estimate-templates?office='.$one)->assertOk();
        $this->get('/estimate-templates?office='.$two)->assertForbidden();
        $this->put('/estimate-templates/'.$two, $this->input())->assertForbidden();
        $this->put('/estimate-templates/'.$one, $this->input())->assertSessionHasNoErrors();
        $this->assertDatabaseHas('office_estimate_templates', ['office_id' => $one, 'revision' => 1]);
        $this->assertDatabaseHas('office_estimate_template_events', ['office_id' => $one, 'actor_id' => $director->id, 'revision' => 1]);
        $this->put('/estimate-templates/'.$one, $this->input())->assertSessionHasErrors('revision');
        $this->assertDatabaseCount('office_estimate_template_events', 1);
        $this->actingAs($this->scopedUser($two, 'zonal_admin'))->put('/estimate-templates/'.$one, $this->input(1))->assertForbidden();
    }

    public function test_provincial_and_system_admin_can_choose_an_office_but_regular_users_cannot(): void
    {
        $one = $this->office('ONE'); $two = $this->office('TWO');
        $this->actingAs($this->scopedUser($one, 'provincial_admin'))->put('/estimate-templates/'.$two, $this->input())->assertSessionHasNoErrors();
        $admin = User::factory()->create(); $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin)->put('/estimate-templates/'.$one, $this->input())->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->create())->get('/estimate-templates')->assertForbidden();
        $this->put('/estimate-templates/'.$one, $this->input(1))->assertForbidden();
        $this->assertDatabaseCount('office_estimate_templates', 2);
    }
}
