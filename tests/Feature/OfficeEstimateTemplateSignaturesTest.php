<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OfficeEstimateTemplateSignaturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_office_signature_labels_are_saved_audited_and_limited_to_1000_characters(): void
    {
        $admin = User::factory()->create(); $admin->forceFill(['is_admin' => true])->save();
        $office = DB::table('offices')->insertGetId(['code' => 'SIGN', 'name' => 'Office', 'type' => 'zonal', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $template = ['circular_number' => '', 'circular_paragraph' => '', 'prepared_text' => 'Prepared officer', 'recommended_text' => 'Recommended officer', 'approved_text' => 'Approved officer', 'sections' => [['title' => 'Section', 'rows' => [['description' => 'Item', 'mode' => 'manual', 'rate' => '', 'quantity' => '', 'people' => '', 'manual' => '']]]]];
        $this->actingAs($admin)->put('/estimate-templates/'.$office, ['revision' => 0, 'template' => $template])->assertSessionHasNoErrors();
        $stored = json_decode(DB::table('office_estimate_templates')->where('office_id', $office)->value('template_data'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('Prepared officer', $stored['prepared_text']);
        $this->assertSame('Recommended officer', $stored['recommended_text']);
        $this->assertSame('Approved officer', $stored['approved_text']);
        $this->assertDatabaseHas('office_estimate_template_events', ['office_id' => $office, 'actor_id' => $admin->id, 'revision' => 1]);
        $this->get('/estimate-templates?office='.$office)->assertOk()->assertInertia(fn (Assert $page) => $page->where('template.prepared_text', 'Prepared officer')->where('template.recommended_text', 'Recommended officer')->where('template.approved_text', 'Approved officer'));
        $template['prepared_text'] = str_repeat('x', 1001);
        $this->put('/estimate-templates/'.$office, ['revision' => 1, 'template' => $template])->assertSessionHasErrors('template.prepared_text');
        $this->assertDatabaseHas('office_estimate_templates', ['office_id' => $office, 'revision' => 1]);
    }
}
