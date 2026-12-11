<?php

namespace Tests\Feature;

use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GlobalSubjectManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_and_edit_a_shared_subject(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $this->actingAs($admin)
            ->post('/subjects', [
                'code' => 'SHARED-01',
                'name' => 'Shared subject',
                'is_active' => true,
            ])
            ->assertRedirect(route('subjects.index'))
            ->assertSessionHasNoErrors();

        $subject = Subject::query()
            ->where('code', 'SHARED-01')
            ->firstOrFail();

        $this->assertNull($subject->office_id);

        $this->get('/subjects')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('subjects/index')
                ->has('subjects', 1)
                ->where('subjects.0.code', 'SHARED-01')
                ->missing('offices')
            );

        $this->get('/subjects/'.$subject->id.'/edit')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('subjects/index')
                ->where('editingSubject.id', $subject->id)
            );

        $this->put('/subjects/'.$subject->id, [
            'code' => 'SHARED-01',
            'name' => 'Updated shared subject',
            'is_active' => true,
        ])
            ->assertRedirect(route('subjects.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('subjects', [
            'id' => $subject->id,
            'code' => 'SHARED-01',
            'name' => 'Updated shared subject',
        ]);
    }

    public function test_guest_and_regular_user_cannot_create_subjects(): void
    {
        $this->post('/subjects', [])
            ->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())
            ->post('/subjects', [
                'code' => 'SHARED-02',
                'name' => 'Another subject',
                'is_active' => true,
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('subjects', 0);
    }
}