<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Protect development seeders from unintended database changes.
 */
abstract class DevelopmentSeeder extends Seeder
{
    /**
     * Verify the application environment and database connection
     * before allowing development demonstration data to be inserted.
     */
    protected function assertSafeSeedingEnvironment(): void
    {
        $environment = app()->environment();

        // Only explicitly approved environments may execute seeders.
        $expected = match ($environment) {
            'local' => [
                'host' => 'db',
                'database' => 'equipment_checkout',
                'username' => 'testuser',
            ],
            'testing' => [
                'host' => 'db_test',
                'database' => 'equipment_rental_test',
                'username' => 'laravel_test',
            ],
            default => throw new RuntimeException(
                'Development seeding requires a local or testing environment.'
            ),
        };

        if (config('database.default') !== 'mysql') {
            throw new RuntimeException(
                'Development seeding requires the MySQL connection.'
            );
        }

        $connection = DB::connection();

        // Verify the configured connection before executing queries.
        if (
            $connection->getDriverName() !== 'mysql'
            || $connection->getConfig('host') !== $expected['host']
            || (string) $connection->getConfig('port') !== '3306'
            || $connection->getDatabaseName() !== $expected['database']
            || $connection->getConfig('username') !== $expected['username']
        ) {
            throw new RuntimeException(
                'Unsafe development seeding database configuration detected.'
            );
        }

        // Verify the database selected by the actual write connection.
        $result = $connection->selectOne(
            'SELECT DATABASE() AS database_name',
            [],
            false
        );

        if ($result->database_name !== $expected['database']) {
            throw new RuntimeException(
                'Connected database does not match the approved seeding database.'
            );
        }
    }

    /**
     * Require coordinated execution within the central database
     * seeding transaction before inserting demonstration records.
     */
    protected function assertCoordinatedSeeding(bool $freshSeed): void
    {
        if (!$freshSeed || DB::transactionLevel() === 0) {
            throw new RuntimeException(
                'Development seeders must be executed through DatabaseSeeder.'
            );
        }
    }
}
