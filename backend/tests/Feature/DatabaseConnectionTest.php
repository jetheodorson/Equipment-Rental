<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseConnectionTest extends TestCase
{
    /**
     * Verify that Laravel is running in the testing environment
     * before performing database connectivity checks.
     */
    public function test_application_uses_testing_environment(): void
    {
        $this->assertTrue(app()->environment('testing'));
    }

    /**
     * Verify that PHPUnit is configured to use the dedicated
     * MySQL testing database instead of the development database.
     */
    public function test_database_configuration_is_isolated(): void
    {
        $this->assertSame('mysql', config('database.default'));

        $this->assertSame(
            'db_test',
            config('database.connections.mysql.host')
        );

        $this->assertSame(
            'equipment_rental_test',
            config('database.connections.mysql.database')
        );

        $this->assertSame(
            'laravel_test',
            config('database.connections.mysql.username')
        );
    }

    /**
     * Establish a database connection and verify the actual
     * database selected by MySQL using a read-only query.
     */
    public function test_laravel_connects_to_testing_database(): void
    {
        $connection = DB::connection();

        $this->assertSame('mysql', $connection->getDriverName());

        $result = $connection->selectOne(
            'SELECT DATABASE() AS database_name'
        );

        $this->assertSame(
            'equipment_rental_test',
            $result->database_name
        );
    }

    /**
     * Verify that MySQL can execute a query and return
     * the expected result without modifying existing data.
     */
    public function test_mysql_executes_read_only_queries(): void
    {
        $result = DB::selectOne('SELECT 1 AS connected');

        $this->assertEquals(1, $result->connected);
    }
}