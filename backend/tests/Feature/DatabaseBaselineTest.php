<?php

namespace Tests\Feature;

use Tests\TestCase;

class DatabaseBaselineTest extends TestCase
{
    /**
     * Verify database isolation before each baseline test.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertIsolatedTestDatabase();
    }

    /**
     * Confirm that baseline testing is restricted to
     * the dedicated MySQL testing environment.
     */
    public function test_baseline_database_is_isolated(): void
    {
        $this->assertSame(
            'equipment_rental_test',
            config('database.connections.mysql.database')
        );
    }
}