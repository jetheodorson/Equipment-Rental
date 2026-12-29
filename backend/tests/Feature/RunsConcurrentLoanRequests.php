<?php

namespace Tests\Feature;

use App\Models\Equipment;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

trait RunsConcurrentLoanRequests
{
    /**
     * @param array<int, array{int, array, string, string}> $requests Actor, payload, path and method.
     * @return array<int, array{int, array}> HTTP status and JSON in request order.
     */
    private function raceLoanRequests(array $requests): array
    {
        $this->assertIsolatedTestDatabase();
        $this->assertCount(2, $requests);

        // Give each competing request its own HTTP kernel, identity and MySQL connection.
        $script = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
            $request = Illuminate\Http\Request::create($argv[3], $argv[4], [], [], [], [
                'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            ], $argv[2]);
            $app->instance('request', $request);
            $kernel->bootstrap();
            $db = Illuminate\Support\Facades\DB::connection();
            if (! $app->environment('testing') || $db->getDriverName() !== 'mysql'
                || $db->getConfig('host') !== 'db_test' || (string) $db->getConfig('port') !== '3306'
                || $db->getConfig('username') !== 'laravel_test'
                || $db->getDatabaseName() !== 'equipment_rental_test'
                || $db->selectOne('SELECT DATABASE() AS db', [], false)->db !== 'equipment_rental_test') {
                throw new RuntimeException('Unexpected loan worker environment.');
            }
            config(['auth_bridge.enabled' => false]);
            Illuminate\Support\Facades\Auth::guard('web')->setUser(App\Models\User::findOrFail((int) $argv[1]));
            $response = $kernel->handle($request);
            echo json_encode([$response->getStatusCode(), $response->getData(true)], JSON_THROW_ON_ERROR);
            $kernel->terminate($request, $response);
            PHP;

        $workers = [];
        $this->assertSame(0, DB::transactionLevel());
        DB::beginTransaction();
        try {
            // Hold a barrier until BOTH workers reach the same row lock.
            Equipment::query()->lockForUpdate()->findOrFail($this->item->id);
            foreach ($requests as [$actorId, $payload, $path, $method]) {
                $worker = new Process([
                    PHP_BINARY, '-r', $script, (string) $actorId, json_encode($payload, JSON_THROW_ON_ERROR), $path, $method,
                ], base_path());
                $worker->setTimeout(30);
                $worker->start();
                $workers[] = $worker;
            }

            $deadline = microtime(true) + 12;
            do {
                $waiting = DB::selectOne(
                    "SELECT COUNT(*) AS total FROM information_schema.PROCESSLIST
                     WHERE ID <> CONNECTION_ID() AND DB = DATABASE()
                     AND LOWER(INFO) LIKE '%from %equipment%for update%'"
                )->total;
                if ((int) $waiting === 2) {
                    break;
                }
                usleep(50000);
            } while (microtime(true) < $deadline && $workers[0]->isRunning() && $workers[1]->isRunning());

            $this->assertSame(2, (int) $waiting, 'Both requests must overlap. '
                .$workers[0]->getErrorOutput().$workers[1]->getErrorOutput()
                .$workers[0]->getOutput().$workers[1]->getOutput());
            DB::commit();

            $results = [];
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
                $results[] = json_decode($worker->getOutput(), true, 512, JSON_THROW_ON_ERROR);
            }

            return $results;
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }
    }
}
