<?php

namespace Tests\Bridge;

use App\Services\AuthBridgeConfiguration;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

abstract class BridgeTestCase extends TestCase
{
    /**
     * Verify integration isolation before every bridge test.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertIsolatedBridgeDatabase();
        $this->assertBridgeConfiguration();
    }

    /**
     * Verify the configured and actual MySQL write connection.
     */
    protected function assertIsolatedBridgeDatabase(): void
    {
        $this->assertTrue(
            app()->environment('testing'),
            'Bridge integration requires the testing environment.'
        );

        $this->assertSame('mysql', config('database.default'));

        $connection = DB::connection();

        $this->assertSame('mysql', $connection->getDriverName());

        $this->assertSame(
            'db_bridge_test',
            $connection->getConfig('host')
        );

        $this->assertSame(
            '3306',
            (string) $connection->getConfig('port')
        );

        $this->assertSame(
            'equipment_bridge_test',
            $connection->getDatabaseName()
        );

        $this->assertSame(
            'bridge_test',
            $connection->getConfig('username')
        );

        // Verify the actual authenticated MySQL write connection.
        $database = $connection->selectOne(
            "SELECT DATABASE() AS database_name,
                    SUBSTRING_INDEX(CURRENT_USER(), '@', 1) AS database_user,
                    @@port AS database_port",
            [],
            false
        );

        $this->assertNotNull($database);

        $this->assertSame(
            'equipment_bridge_test',
            $database->database_name
        );

        $this->assertSame(
            'bridge_test',
            $database->database_user
        );

        $this->assertSame(
            '3306',
            (string) $database->database_port
        );
    }

    /**
     * Verify authenticated communication is explicitly enabled
     * and restricted to the internal Express testing service.
     */
    protected function assertBridgeConfiguration(): void
    {
        $configuration = app(AuthBridgeConfiguration::class);

        $this->assertTrue($configuration->isEnabled());

        $this->assertSame(
            'http://app:3000',
            config('auth_bridge.url')
        );

        $configuration->validate();
    }
}
