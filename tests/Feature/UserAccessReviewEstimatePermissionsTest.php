<?php

namespace Tests\Feature;

use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class UserAccessReviewEstimatePermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_provincial_estimate_gates_match_page_excel_pdf_and_account_status(): void
    {
        $admin = User::factory()->create(); $admin->forceFill(['is_admin' => true])->save();
        $user = User::factory()->create(['name' => 'Estimate Review Target']);
        DB::table('user_access_assignments')->insert(['user_id' => $user->id, 'role' => 'provincial_admin', 'office_id' => null, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($admin);
        $query = '?search=Estimate%20Review%20Target';
        $this->get('/user-management/access-review'.$query)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 1)->where('users.data.0.estimate_drafts_allowed', false)
            ->where('users.data.0.estimate_templates_allowed', true)->where('users.data.0.estimate_references_allowed', true)
            ->where('users.data.0.estimate_approvals_allowed', true));
        $response = $this->get('/user-management/access-review/export/excel'.$query)->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'estimate_review_');
        try {
            file_put_contents($path, $response->streamedContent());
            $book = IOFactory::createReader('Xlsx')->load($path);
            try {
                $sheet = $book->getActiveSheet();
                $this->assertSame('Estimate drafts (gate)', $sheet->getCell('Q1')->getValue());
                $this->assertSame('Not allowed', $sheet->getCell('Q2')->getValue());
                foreach (['R', 'S', 'T'] as $column) $this->assertSame('Allowed', $sheet->getCell($column.'2')->getValue());
            } finally { $book->disconnectWorksheets(); }
        } finally { unlink($path); }
        $pdf = Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->with('a4', 'landscape')->andReturnSelf();
        $pdf->shouldReceive('download')->once()->with('user-access-review.pdf')->andReturn(response('pdf'));
        Pdf::shouldReceive('loadView')->once()->withArgs(fn ($view, $data) => $view === 'pdf.user-access-review' && $data['rows']->count() === 1
            && ! $data['rows']->first()->estimate_drafts_allowed && $data['rows']->first()->estimate_templates_allowed
            && $data['rows']->first()->estimate_references_allowed && $data['rows']->first()->estimate_approvals_allowed)->andReturn($pdf);
        $this->get('/user-management/access-review/export/pdf'.$query)->assertOk();
        DB::table('users')->where('id', $user->id)->update(['is_active' => false]);
        $this->get('/user-management/access-review'.$query)->assertInertia(fn (Assert $page) => $page
            ->where('users.data.0.estimate_drafts_allowed', false)->where('users.data.0.estimate_templates_allowed', false)
            ->where('users.data.0.estimate_references_allowed', false)->where('users.data.0.estimate_approvals_allowed', false));
    }
}
