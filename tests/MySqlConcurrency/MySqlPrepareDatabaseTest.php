<?php

namespace Tests\MySqlConcurrency;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MySqlPrepareDatabaseTest extends TestCase
{
    public function test_prepare_tables_only_in_the_dedicated_database(): void
    {
        $connection = DB::connection();

        $this->assertSame(
            'mysql',
            $connection->getDriverName(),
            'The preparation must use MySQL.'
        );

        $this->assertSame(
            'education_aip_budget_concurrency_test',
            $connection->getDatabaseName(),
            'Refusing to prepare tables outside the dedicated test database.'
        );

        $selected = $connection->selectOne(
            'SELECT DATABASE() AS database_name'
        );

        $this->assertSame(
            'education_aip_budget_concurrency_test',
            $selected->database_name,
            'The selected MySQL database is not the dedicated test database.'
        );

        $result = $connection->selectOne(
            'SELECT COUNT(*) AS table_count
             FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = ?',
            ['education_aip_budget_concurrency_test']
        );

        if ((int) $result->table_count > 0) {
            $migrationTable = $connection->selectOne(
                'SELECT COUNT(*) AS table_count
                 FROM INFORMATION_SCHEMA.TABLES
                 WHERE TABLE_SCHEMA = ?
                   AND TABLE_NAME = ?',
                [
                    'education_aip_budget_concurrency_test',
                    'migrations',
                ]
            );

            $this->assertSame(
                1,
                (int) $migrationTable->table_count,
                'The database is not empty and has no migrations table. Inspect it before continuing.'
            );

            // No tables are deleted or recreated.
            return;
        }

        $exitCode = Artisan::call('migrate', [
            '--database' => 'mysql',
            '--force' => true,
        ]);

        $this->assertSame(
            0,
            $exitCode,
            'The test database migrations failed: '.Artisan::output()
        );

        $this->assertGreaterThan(
            0,
            $connection->table('migrations')->count(),
            'No completed migrations were recorded.'
        );
    }
}