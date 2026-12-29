<?php

namespace Tests\Feature;

use App\Http\Controllers\BorrowerLoanController;
use App\Models\Equipment;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use PDOException;

final class BorrowerLoanTest extends EquipmentCheckoutTestCase
{
    private const MY_LOANS = '/api/loans/my';

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->borrower, 'web');
        $this->withHeader('Accept', 'application/json');
    }

    public function test_native_route_requires_active_account_sanctum_and_borrower_gate(): void
    {
        $route = Route::getRoutes()->match(Request::create(self::MY_LOANS));
        $this->assertSame(BorrowerLoanController::class, $route->getControllerClass());
        foreach (['auth.active', 'auth:sanctum', 'can:access-borrower'] as $middleware) {
            $this->assertContains($middleware, $route->gatherMiddleware());
        }
    }

    public function test_database_calendar_controls_order_status_and_exact_date_strings(): void
    {
        // Freeze MySQL just after local midnight, still the previous day in UTC.
        DB::statement("SET SESSION time_zone = '+12:00'");
        DB::statement("SET timestamp = UNIX_TIMESTAMP('2032-03-01 00:01:00')");
        try {
            foreach (['2032-03-02', '2032-02-29', '2032-03-01'] as $date) {
                Loan::factory()->create([
                    'borrower_id' => $this->borrower->id,
                    'equipment_id' => Equipment::factory()->create([
                        'name' => "Camera $date", 'status' => 'checked_out',
                    ])->id,
                    'checkout_date' => '2032-02-28 23:59:59',
                    'due_date' => $date,
                ]);
            }

            $expected = [];
            foreach (['2032-02-29' => 'overdue', '2032-03-01' => 'active', '2032-03-02' => 'active'] as $date => $status) {
                $expected[] = [
                    'item_name' => "Camera $date",
                    'checkout_date' => '2032-02-28 23:59:59',
                    'due_date' => $date,
                    'status' => $status,
                ];
            }

            $this->get(self::MY_LOANS)->assertOk()->assertExactJson(['loans' => $expected]);
            Http::assertNothingSent();
        } finally {
            DB::statement('SET timestamp = 0');
            DB::statement('SET SESSION time_zone = DEFAULT');
        }
    }

    public function test_one_joined_read_preserves_all_records_and_never_forwards(): void
    {
        config(['auth_bridge.enabled' => true]);
        Loan::factory()->count(12)->create(['borrower_id' => $this->borrower->id]);
        Loan::factory()->create();
        $original = [];
        foreach (['users', 'equipment', 'loans'] as $table) {
            $original[$table] = DB::table($table)->orderBy('id')->get();
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->get(self::MY_LOANS);
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }

        $response->assertOk()->assertJsonCount(12, 'loans');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        // The web guard is already populated by actingAs().
        $this->assertCount(1, $queries);
        $this->assertStringContainsString('join `equipment`', strtolower($queries[0]['query']));
        foreach ($original as $table => $rows) {
            $this->assertEquals($rows, DB::table($table)->orderBy('id')->get());
        }
        Http::assertNothingSent();
    }

    private function asAccount(User $user): self
    {
        // Separate HTTP clients must not share Sanctum's cached request guard.
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    public function test_checkout_return_and_reissue_follow_the_current_owner_only(): void
    {
        $other = User::factory()->create();
        $empty = ['message' => 'You currently have no active loans.', 'loans' => []];
        $this->get(self::MY_LOANS)->assertOk()->assertExactJson($empty);
        $this->asAccount($this->staff)->postJson(self::CHECKOUT, $this->payload)->assertOk();
        $loan = Loan::sole();

        $this->asAccount($this->borrower)->get(self::MY_LOANS)->assertOk()
            ->assertJsonCount(1, 'loans')->assertJsonPath('loans.0.item_name', $this->item->name)
            ->assertJsonPath('loans.0.due_date', $this->payload['due_date']);
        $this->asAccount($other)->get(self::MY_LOANS)->assertOk()->assertExactJson($empty);

        $this->asAccount($this->staff)->patchJson("/api/loans/{$loan->id}/return", [
            'condition' => 'good',
        ])->assertOk();
        $this->asAccount($this->borrower)->get(self::MY_LOANS)->assertOk()->assertExactJson($empty);
        $this->asAccount($this->staff)->postJson(self::CHECKOUT, [
            ...$this->payload, 'borrower_id' => $other->id,
        ])->assertOk();
        $this->asAccount($this->borrower)->get(self::MY_LOANS)->assertOk()->assertExactJson($empty);
        $this->asAccount($other)->get(self::MY_LOANS)->assertOk()
            ->assertJsonCount(1, 'loans')->assertJsonPath('loans.0.item_name', $this->item->name);
        $this->assertNotNull($loan->fresh()->return_date);
        $this->assertDatabaseCount('loans', 2);
        Http::assertNothingSent();
    }

    public function test_invalid_inputs_and_direct_staff_paths_cannot_expand_access(): void
    {
        $other = Loan::factory()->create()->borrower_id;
        foreach (["borrower_id=$other", "user[id]=$other", 'status=returned', 'page=1'] as $query) {
            $this->get(self::MY_LOANS.'?'.$query)->assertStatus(400)
                ->assertExactJson(['error' => 'Unsupported resource request.']);
        }
        foreach (['{}', '{"borrower_id":'.$other.'}', 'invalid'] as $body) {
            $this->call('GET', self::MY_LOANS, [], [], [], [], $body)->assertStatus(400)
                ->assertExactJson(['error' => 'Unexpected request body.']);
        }
        $this->postJson(self::MY_LOANS, [], ['X-HTTP-Method-Override' => 'GET'])->assertStatus(405);
        $this->get(self::MY_LOANS."/$other")->assertNotFound();
        foreach (['', '/active', '/overdue', "/borrower/$other", "/borrower/history/$other"] as $path) {
            $this->get('/api/loans'.$path)->assertForbidden()->assertJsonMissingPath('loans');
        }
        Http::assertNothingSent();
    }

    public function test_database_failure_is_sanitized_and_is_not_an_empty_result(): void
    {
        DB::connection()->beforeExecuting(static function (string $sql): void {
            if (str_contains($sql, 'from `loans`')) {
                throw new QueryException('mysql', $sql, [], new PDOException('Private diagnostics'));
            }
        });
        $this->get(self::MY_LOANS)->assertStatus(500)
            ->assertExactJson(['error' => 'Failed to fetch loans']);
        Http::assertNothingSent();
    }
}
