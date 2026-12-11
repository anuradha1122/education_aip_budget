<?php

namespace Tests\Feature;

use App\Services\SubjectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SubjectServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_shared_subject_and_normalises_details(): void
    {
        $subject = app(SubjectService::class)->create([
            'code' => ' sub-01 ',
            'name' => ' Test subject ',
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('subjects', [
            'id' => $subject->id,
            'office_id' => null,
            'code' => 'SUB-01',
            'name' => 'Test subject',
            'is_active' => true,
        ]);
    }

    public function test_it_rejects_a_duplicate_code_across_the_system(): void
    {
        $service = app(SubjectService::class);

        $service->create([
            'code' => 'SUB-01',
            'name' => 'First subject',
            'is_active' => true,
        ]);

        try {
            $service->create([
                'code' => ' sub-01 ',
                'name' => 'Duplicate subject',
                'is_active' => true,
            ]);

            $this->fail('A duplicate subject code must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('code', $exception->errors());
        }

        $this->assertDatabaseCount('subjects', 1);
    }

    public function test_it_requires_a_subject_code(): void
    {
        try {
            app(SubjectService::class)->create([
                'code' => '',
                'name' => 'Test subject',
                'is_active' => true,
            ]);

            $this->fail('A subject code is required.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('code', $exception->errors());
        }

        $this->assertDatabaseCount('subjects', 0);
    }

    public function test_it_allows_a_subject_to_keep_its_code_when_updated(): void
    {
        $service = app(SubjectService::class);

        $subject = $service->create([
            'code' => 'SUB-01',
            'name' => 'Original name',
            'is_active' => true,
        ]);

        $service->update($subject, [
            'code' => ' sub-01 ',
            'name' => 'Updated name',
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('subjects', [
            'id' => $subject->id,
            'code' => 'SUB-01',
            'name' => 'Updated name',
        ]);
    }

    public function test_it_rejects_changing_a_subject_to_an_existing_code(): void
    {
        $service = app(SubjectService::class);

        $service->create([
            'code' => 'SUB-01',
            'name' => 'First subject',
            'is_active' => true,
        ]);

        $second = $service->create([
            'code' => 'SUB-02',
            'name' => 'Second subject',
            'is_active' => true,
        ]);

        try {
            $service->update($second, [
                'code' => ' sub-01 ',
                'name' => 'Second subject',
                'is_active' => true,
            ]);

            $this->fail('An existing subject code must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('code', $exception->errors());
        }

        $this->assertDatabaseHas('subjects', [
            'id' => $second->id,
            'code' => 'SUB-02',
        ]);
    }

    public function test_it_deactivates_a_subject_without_deleting_it(): void
    {
        $service = app(SubjectService::class);

        $subject = $service->create([
            'code' => 'SUB-01',
            'name' => 'Test subject',
            'is_active' => true,
        ]);

        $service->deactivate($subject);

        $this->assertDatabaseHas('subjects', [
            'id' => $subject->id,
            'is_active' => false,
        ]);

        $this->assertDatabaseCount('subjects', 1);
    }
}