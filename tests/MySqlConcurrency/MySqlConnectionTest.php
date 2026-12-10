<?php

namespace Tests\MySqlConcurrency;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MySqlConnectionTest extends TestCase
{
    public function test_connection_points_to_the_dedicated_mysql_database(): void
    {
        $connection = DB::connection();

        $this->assertSame(
            'mysql',
            $connection->getDriverName()
        );

        $this->assertSame(
            'education_aip_budget_concurrency_test',
            $connection->getDatabaseName()
        );

        $database = $connection->selectOne(
            'SELECT DATABASE() AS database_name'
        );

        $this->assertSame(
            'education_aip_budget_concurrency_test',
            $database->database_name
        );
    }
}