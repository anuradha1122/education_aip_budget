<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseCategoryRetiredTest extends TestCase
{
    use RefreshDatabase;

    public function test_separate_expense_category_pages_are_unavailable(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin)->get('/expense-categories')->assertNotFound();
        $this->post('/expense-categories', [])->assertNotFound();
        $this->get('/expense-categories/import')->assertNotFound();
    }
}
