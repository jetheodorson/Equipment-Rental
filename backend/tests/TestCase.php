<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /**
     * Verify database isolation before executing migrations,
     * resetting tables, or modifying automated test data.
     */
    protected function assertIsolatedTestDatabase(): void
    {
        // Verify the application environment before connecting.
        $this->assertTrue(
            app()->environment('testing'),
            'Database operations require the testing environment.'
        );

        $this->assertSame(
            'mysql',
            config('database.default'),
            'Unexpected default database connection.'
        );

        $connection = DB::connection();

        $this->assertSame(
            'mysql',
            $connection->getDriverName(),
            'Database operations require MySQL.'
        );

        $this->assertSame(
            'db_test',
            $connection->getConfig('host'),
            'Unsafe database host detected.'
        );

        $this->assertSame(
            '3306',
            (string) $connection->getConfig('port'),
            'Unexpected database port detected.'
        );

        $this->assertSame(
            'equipment_rental_test',
            $connection->getDatabaseName(),
            'Unsafe database configuration detected.'
        );

        $this->assertSame(
            'laravel_test',
            $connection->getConfig('username'),
            'Unexpected database username detected.'
        );

        // Verify the database selected by the actual write connection.
        $result = $connection->selectOne(
            'SELECT DATABASE() AS database_name',
            [],
            false
        );

        $this->assertSame(
            'equipment_rental_test',
            $result->database_name,
            'Connected database is not the isolated testing database.'
        );
    }
}