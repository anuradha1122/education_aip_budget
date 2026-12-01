<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class UserAccessReviewEstimateRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_director_gates_follow_officer_status_and_excel_matches(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $office = DB::table('offices')->insertGetId(['code' => 'TEST-O', 'name' => 'Test office', 'type' => 'zonal', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $designation = DB::table('designations')->insertGetId(['code' => 'TEST-D', 'name' => 'Director', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $officer = DB::table('officers')->insertGetId(['office_id' => $office, 'designation_id' => $designation, 'name' => 'Test director', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $director = User::factory()->create(['name' => 'Scope Review Director']);
        DB::table('user_access_assignments')->insert(['user_id' => $director->id, 'role' => 'subject_director', 'office_id' => $office, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_officer_links')->insert(['user_id' => $director->id, 'officer_id' => $officer, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($admin);
        $query = '?search=Scope%20Review%20Director';
        $this->get('/user-management/access-review'.$query)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 1)->where('users.data.0.estimate_drafts_allowed', true)
            ->where('users.data.0.estimate_templates_allowed', true)->where('users.data.0.estimate_references_allowed', false)
            ->where('users.data.0.estimate_approvals_allowed', false));
        $response = $this->get('/user-management/access-review/export/excel'.$query)->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'role_review_');
        try {
            file_put_contents($path, $response->streamedContent());
            $book = IOFactory::createReader('Xlsx')->load($path);
            try {
                $sheet = $book->getActiveSheet();
                $this->assertSame('Allowed', $sheet->getCell('Q2')->getValue());
                $this->assertSame('Allowed', $sheet->getCell('R2')->getValue());
                $this->assertSame('Not allowed', $sheet->getCell('S2')->getValue());
                $this->assertSame('Not allowed', $sheet->getCell('T2')->getValue());
            } finally { $book->disconnectWorksheets(); }
        } finally { unlink($path); }
        DB::table('officers')->where('id', $officer)->update(['is_active' => false]);
        $this->get('/user-management/access-review'.$query)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('users.data.0.estimate_drafts_allowed', false)->where('users.data.0.estimate_templates_allowed', false)
            ->where('users.data.0.estimate_references_allowed', false)->where('users.data.0.estimate_approvals_allowed', false));
    }

    public function test_zonal_admin_gate_indicators_follow_active_office(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $office = DB::table('offices')->insertGetId(['code' => 'TEST-Z', 'name' => 'Test zone', 'type' => 'zonal', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $zonal = User::factory()->create(['name' => 'Scope Review Zonal']);
        DB::table('user_access_assignments')->insert(['user_id' => $zonal->id, 'role' => 'zonal_admin', 'office_id' => $office, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($admin);
        $url = '/user-management/access-review?search=Scope%20Review%20Zonal';
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 1)->where('users.data.0.estimate_drafts_allowed', false)
            ->where('users.data.0.estimate_templates_allowed', true)->where('users.data.0.estimate_references_allowed', true)
            ->where('users.data.0.estimate_approvals_allowed', true));
        DB::table('offices')->where('id', $office)->update(['is_active' => false]);
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('users.data.0.estimate_drafts_allowed', false)->where('users.data.0.estimate_templates_allowed', false)
            ->where('users.data.0.estimate_references_allowed', false)->where('users.data.0.estimate_approvals_allowed', false));
    }
}
