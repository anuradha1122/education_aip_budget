<?php

namespace Tests\Feature;

use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class SubjectImportValidationTest extends TestCase
{
    use RefreshDatabase;

    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    public function test_a_guest_cannot_open_the_import_page(): void
    {
        $this->get('/subjects/import')
            ->assertRedirect(route('login'));
    }

    public function test_a_regular_user_cannot_validate_an_import(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/subjects/import/validate')
            ->assertForbidden();
    }

    public function test_an_administrator_can_validate_without_saving(): void
    {
        $file = $this->workbook([
            [' sub-01 ', 'Test subject', 'Active'],
        ]);

        $this->actingAs($this->administrator())
            ->post('/subjects/import/validate', ['file' => $file])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('subjects/import')
                ->where('result.total', 1)
                ->where('result.invalid', 0)
                ->where('result.rows.0.code', 'SUB-01')
                ->where('result.rows.0.name', 'Test subject')
                ->where('result.rows.0.status', 'active')
                ->where('result.rows.0.errors', [])
            );

        $this->assertDatabaseCount('subjects', 0);
        $this->assertDatabaseCount('subject_audit_events', 0);
    }

    public function test_duplicate_and_invalid_rows_are_reported(): void
    {
        Subject::create([
            'office_id' => null,
            'code' => 'EXISTING',
            'name' => 'Existing subject',
            'is_active' => true,
        ]);

        $file = $this->workbook([
            ['EXISTING', 'Existing code', 'active'],
            ['NEW-01', 'First occurrence', 'active'],
            ['new-01', 'Duplicate', 'inactive'],
            ['NEW-02', 'Invalid status', 'unknown'],
            ['NEW-03', 'Valid subject', 'active'],
        ]);

        $this->actingAs($this->administrator())
            ->post('/subjects/import/validate', ['file' => $file])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('subjects/import')
                ->where('result.total', 5)
                ->where('result.invalid', 3)
                ->where(
                    'result.rows.0.errors.0',
                    'The subject code already exists in the system.'
                )
                ->where('result.rows.1.errors', [])
                ->where(
                    'result.rows.2.errors.0',
                    'The subject code is duplicated in this file.'
                )
                ->has('result.rows.3.errors', 1)
                ->where('result.rows.4.errors', [])
            );

        $this->assertDatabaseCount('subjects', 1);
        $this->assertDatabaseCount('subject_audit_events', 0);
    }

    private function administrator(): User
    {
        $user = User::factory()->create();

        $user->forceFill([
            'is_admin' => true,
        ])->save();

        return $user;
    }

    private function workbook(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'subject_import_');

        $this->assertNotFalse($path);

        $this->temporaryFiles[] = $path;

        $spreadsheet = new Spreadsheet();

        try {
            $spreadsheet->getActiveSheet()->fromArray([
                ['Subject code', 'Subject name', 'Status'],
                ...$rows,
            ]);

            (new Xlsx($spreadsheet))->save($path);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        return new UploadedFile(
            $path,
            'subject-import.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }
}