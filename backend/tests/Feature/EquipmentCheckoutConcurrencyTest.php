<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;

final class EquipmentCheckoutConcurrencyTest extends EquipmentCheckoutTestCase
{
    use RunsConcurrentManagementTransactions;

    public static function accountChanges(): array
    {
        return [
            ['borrower', 'role', 'lab_staff', 409],
            ['borrower', 'is_active', 0, 409],
            ['staff', 'role', 'borrower', 403],
            ['staff', 'is_active', 0, 401],
        ];
    }

    #[DataProvider('accountChanges')]
    public function test_checkout_uses_locked_account_state(
        string $account, string $field, string|int $value, int $status
    ): void {
        $this->runConcurrentTransaction([
            [
                'sql' => "UPDATE users SET {$field} = ? WHERE id = ?",
                'bindings' => [$value, $this->{$account}->id],
            ],
        ], fn () => $this->postJson(self::CHECKOUT, $this->payload), 'user_lock')
            ->assertStatus($status);
        $this->assertNoCheckout();
    }

    public function test_two_concurrent_native_requests_create_exactly_one_active_loan(): void
    {
        $this->assertIsolatedTestDatabase();
        $lead = User::factory()->create(['role' => 'department_lead']);
        $other = User::factory()->create();
        $requests = [
            [$this->staff->id, $this->payload],
            [$lead->id, ['borrower_id' => $other->id] + $this->payload],
        ];

        // Give each competing request its own HTTP kernel, identity and MySQL connection.
        $script = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
            $request = Illuminate\Http\Request::create('/api/loans/checkout', 'POST', [], [], [], [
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
                throw new RuntimeException('Unexpected checkout worker environment.');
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
            foreach ($requests as [$actorId, $payload]) {
                $worker = new Process([
                    PHP_BINARY, '-r', $script, (string) $actorId, json_encode($payload, JSON_THROW_ON_ERROR),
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
            foreach ($workers as $index => $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
                [$status, $body] = json_decode($worker->getOutput(), true, 512, JSON_THROW_ON_ERROR);
                $results[$status] = [$requests[$index][1]['borrower_id'], $body];
            }
            $this->assertArrayHasKey(200, $results);
            $this->assertArrayHasKey(409, $results);
            $this->assertSame(['message' => 'Equipment checked out successfully!'], $results[200][1]);
            $this->assertSame(['error' => 'Equipment is not available.'], $results[409][1]);
            $loan = Loan::sole();
            $this->assertSame($results[200][0], $loan->borrower_id);
            $this->assertSame($this->item->id, $loan->active_equipment_id);
            $this->assertSame('checked_out', $this->item->fresh()->status);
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
