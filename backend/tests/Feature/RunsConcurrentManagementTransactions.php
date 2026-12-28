<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Process\Process;

trait RunsConcurrentManagementTransactions
{
    /**
     * Execute an independent MySQL transaction while a native
     * management request attempts to acquire a lock.
     *
     * The independent process waits until MySQL observes the
     * competing Laravel query before committing its transaction.
     *
     * @param array<int, array{sql: string, bindings: array<int, mixed>}> $statements
     */
    private function runConcurrentTransaction(
        array $statements,
        callable $request,
        string $expectedQuery = 'equipment_lock'
    ): TestResponse {
        $this->assertIsolatedTestDatabase();

        $this->assertSame(0, DB::transactionLevel());

        // Identify the Laravel connection executing the competing request.
        $connectionId = (int) DB::selectOne(
            'SELECT CONNECTION_ID() AS connection_id',
            [],
            false
        )->connection_id;

        $script = <<<'PHP'
            $pdo = new PDO(
                'mysql:host=db_test;port=3306;dbname=equipment_rental_test',
                'laravel_test',
                getenv('DB_PASSWORD'),
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );

            if ($pdo->query('SELECT DATABASE()')->fetchColumn()
                !== 'equipment_rental_test') {
                exit(2);
            }

            $pdo->exec('SET SESSION innodb_lock_wait_timeout = 15');

            $statements = json_decode(
                $argv[1],
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $connectionId = (int) $argv[2];
            $expectedQuery = $argv[3];

            try {
                $pdo->beginTransaction();

                // Execute the competing operation without committing.
                foreach ($statements as $statement) {
                    $query = $pdo->prepare($statement['sql']);

                    $query->execute($statement['bindings']);

                    $query->closeCursor();
                }

                // Signal that the independent transaction holds its locks.
                echo "LOCK_ACQUIRED\n";
                flush();

                $monitor = $pdo->prepare(
                    'SELECT INFO
                     FROM information_schema.PROCESSLIST
                     WHERE ID = ?
                     AND DB = DATABASE()'
                );

                $deadline = microtime(true) + 12;
                $detected = false;

                while (microtime(true) < $deadline) {
                    $monitor->execute([$connectionId]);

                    $query = $monitor->fetchColumn();

                    $monitor->closeCursor();

                    if (is_string($query)) {
                        $normalized = strtolower(
                            str_replace('`', '', $query)
                        );

                        $detected = match ($expectedQuery) {
                            'equipment_lock' =>
                                str_contains($normalized, 'from equipment')
                                && str_contains($normalized, 'for update'),

                            'equipment_insert' =>
                                str_contains($normalized, 'insert into equipment'),

                            'equipment_update' =>
                                str_contains($normalized, 'update equipment set'),

                            'user_lock' =>
                                str_contains($normalized, 'from users')
                                && str_contains($normalized, 'for update'),

                            'user_insert' =>
                                str_contains($normalized, 'insert into users'),

                            default => false,
                        };

                        if ($detected) {
                            break;
                        }
                    }

                    usleep(50000);
                }

                if (! $detected) {
                    $pdo->rollBack();

                    fwrite(
                        STDERR,
                        'The competing Laravel query was not observed.'
                    );

                    exit(3);
                }

                // Release locks only after observing the competing query.
                $pdo->commit();

                echo "COMPETING_QUERY_DETECTED\n";
                echo "TRANSACTION_COMMITTED\n";

                exit(0);
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw $exception;
            }
            PHP;

        $process = new Process([
            PHP_BINARY,
            '-r',
            $script,
            json_encode($statements, JSON_THROW_ON_ERROR),
            (string) $connectionId,
            $expectedQuery,
        ]);

        $process->setTimeout(30);

        try {
            $process->start();

            $ready = $process->waitUntil(
                static function (string $type, string $output): bool {
                    return $type === Process::OUT
                        && str_contains($output, 'LOCK_ACQUIRED');
                }
            );

            $this->assertTrue(
                $ready,
                'The independent transaction did not acquire its locks. '
                    .$process->getErrorOutput()
                    .$process->getOutput()
            );

            // Execute the actual Laravel management endpoint.
            $response = $request();

            $process->wait();

            $this->assertTrue(
                $process->isSuccessful(),
                $process->getErrorOutput().$process->getOutput()
            );

            $this->assertStringContainsString(
                'COMPETING_QUERY_DETECTED',
                $process->getOutput()
            );

            $this->assertStringContainsString(
                'TRANSACTION_COMMITTED',
                $process->getOutput()
            );

            $this->assertSame(0, DB::transactionLevel());

            return $response;
        } finally {
            if ($process->isRunning()) {
                $process->stop();
            }

            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }
    }

    /**
     * Build an independent checkout transaction using the existing
     * equipment locking and active loan creation sequence.
     *
     * @return array<int, array{sql: string, bindings: array<int, mixed>}>
     */
    private function checkoutStatements(
        Equipment $equipment,
        User $borrower
    ): array {
        return [
            [
                'sql' => 'SELECT id FROM equipment WHERE id = ? FOR UPDATE',
                'bindings' => [$equipment->id],
            ],
            [
                'sql' => 'SELECT id FROM users WHERE id = ? FOR UPDATE',
                'bindings' => [$borrower->id],
            ],
            [
                'sql' => 'INSERT INTO loans
                          (borrower_id, equipment_id, checkout_date, due_date)
                          VALUES (?, ?, NOW(), DATE_ADD(CURDATE(), INTERVAL 7 DAY))',
                'bindings' => [
                    $borrower->id,
                    $equipment->id,
                ],
            ],
            [
                'sql' => 'UPDATE equipment SET status = ? WHERE id = ?',
                'bindings' => [
                    'checked_out',
                    $equipment->id,
                ],
            ],
        ];
    }
}
