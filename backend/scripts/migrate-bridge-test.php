<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Output\ConsoleOutput;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';

$kernel = $app->make(Kernel::class);

$kernel->bootstrap();

try {
    // Reject execution outside the automated testing environment.
    if (! $app->environment('testing')) {
        throw new RuntimeException(
            'Authentication bridge migrations require testing mode.'
        );
    }

    // Verify Laravel's selected database connection.
    if (config('database.default') !== 'mysql') {
        throw new RuntimeException(
            'Unexpected default database connection.'
        );
    }

    $connection = DB::connection();

    // Verify the resolved database configuration.
    if (
        $connection->getDriverName() !== 'mysql'
        || $connection->getConfig('host') !== 'db_bridge_test'
        || (string) $connection->getConfig('port') !== '3306'
        || $connection->getDatabaseName() !== 'equipment_bridge_test'
        || $connection->getConfig('username') !== 'bridge_test'
    ) {
        throw new RuntimeException(
            'Unsafe authentication bridge database configuration.'
        );
    }

    // Verify the actual MySQL write connection before migration.
    $database = $connection->selectOne(
        'SELECT DATABASE() AS database_name,
                SUBSTRING_INDEX(CURRENT_USER(), \'@\', 1) AS database_user,
                @@port AS database_port',
        [],
        false
    );

    if (
        $database === null
        || $database->database_name !== 'equipment_bridge_test'
        || $database->database_user !== 'bridge_test'
        || (string) $database->database_port !== '3306'
    ) {
        throw new RuntimeException(
            'Unsafe authentication bridge database connection.'
        );
    }

    echo "Authentication bridge database isolation verified.\n";

    // Execute Laravel migrations only after successful verification.
    $exitCode = $kernel->call('migrate', [
        '--no-interaction' => true,
    ], new ConsoleOutput());

    exit($exitCode);
} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "Authentication bridge database verification or migration failed.\n"
    );

    exit(1);
}
