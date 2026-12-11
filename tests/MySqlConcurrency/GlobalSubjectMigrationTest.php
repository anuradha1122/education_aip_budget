<?php

namespace Tests\MySqlConcurrency;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GlobalSubjectMigrationTest extends TestCase
{
    public function test_migration_preserves_subjects_and_assignments_in_the_dedicated_mysql_database(): void
    {
        $connection = DB::connection();

        $this->assertSame(
            'mysql',
            $connection->getDriverName(),
            'This test must use MySQL.'
        );

        $this->assertSame(
            'education_aip_budget_concurrency_test',
            $connection->getDatabaseName(),
            'Refusing to run the migration outside the dedicated test database.'
        );

        $selected = $connection->selectOne(
            'SELECT DATABASE() AS database_name'
        );

        $this->assertSame(
            'education_aip_budget_concurrency_test',
            $selected->database_name,
            'The selected MySQL database is not the dedicated test database.'
        );

        $subjectsBefore = $connection->table('subjects')
            ->orderBy('id')
            ->get(['id', 'office_id', 'code', 'name', 'is_active'])
            ->toArray();

        $assignmentsBefore = $connection->table('officer_subject_assignments')
            ->orderBy('id')
            ->get(['id', 'officer_id', 'subject_id', 'ended_at'])
            ->toArray();

        $exitCode = Artisan::call('migrate', [
            '--database' => 'mysql',
            '--path' => 'database/migrations/2026_12_11_182636_make_subject_codes_global.php',
            '--force' => true,
        ]);

        $this->assertSame(
            0,
            $exitCode,
            'The global subject migration failed: '.Artisan::output()
        );

        $this->assertSame(
            $subjectsBefore,
            $connection->table('subjects')
                ->orderBy('id')
                ->get(['id', 'office_id', 'code', 'name', 'is_active'])
                ->toArray()
        );

        $this->assertSame(
            $assignmentsBefore,
            $connection->table('officer_subject_assignments')
                ->orderBy('id')
                ->get(['id', 'officer_id', 'subject_id', 'ended_at'])
                ->toArray()
        );

        $column = $connection->selectOne(
            'SELECT IS_NULLABLE AS is_nullable
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = ?
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?',
            [
                'education_aip_budget_concurrency_test',
                'subjects',
                'office_id',
            ]
        );

        $this->assertNotNull($column);
        $this->assertSame('YES', $column->is_nullable);

        $index = $connection->selectOne(
            'SELECT NON_UNIQUE AS non_unique
             FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = ?
               AND TABLE_NAME = ?
               AND INDEX_NAME = ?
               AND COLUMN_NAME = ?',
            [
                'education_aip_budget_concurrency_test',
                'subjects',
                'subjects_code_global_unique',
                'code',
            ]
        );

        $this->assertNotNull($index);
        $this->assertSame(0, (int) $index->non_unique);

        $this->assertTrue(
            $connection->table('migrations')
                ->where(
                    'migration',
                    '2026_12_11_182636_make_subject_codes_global'
                )
                ->exists()
        );
    }
}