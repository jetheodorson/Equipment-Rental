<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseConnectionTest extends TestCase
{
    public function test_laravel_can_connect_to_mysql(): void
    {
        $connection = DB::connection('mysql');

        $this->assertSame('mysql', $connection->getDriverName());

        $result = $connection->selectOne('SELECT 1 AS connected');

        $this->assertEquals(1, $result->connected);
    }
}