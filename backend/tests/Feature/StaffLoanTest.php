<?php

namespace Tests\Feature;

use App\Http\Controllers\StaffLoanController;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;

final class StaffLoanTest extends EquipmentCheckoutTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Bodyless requests match the SPA. getJson() sends a JSON array.
        $this->withHeader('Accept', 'application/json');
    }

    public static function reads(): array
    {
        return [
            'all' => ['/api/loans', 'viewAny'],
            'active' => ['/api/loans/active', 'viewActiveLoans'],
            'overdue' => ['/api/loans/overdue', 'viewOverdueLoans'],
            'borrower' => ['/api/loans/borrower/%d', 'viewBorrowerLoans'],
            'history' => ['/api/loans/borrower/history/%d', 'viewBorrowerHistory'],
        ];
    }

    public static function paths(): iterable
    {
        foreach (self::reads() as $name => [$path]) {
            yield $name => [$path];
        }
    }

    #[DataProvider('reads')]
    public function test_native_policy_and_role_matrix(string $pattern, string $ability): void
    {
        $path = sprintf($pattern, $this->borrower->id);
        $route = Route::getRoutes()->match(Request::create($path));
        $this->assertSame(StaffLoanController::class, $route->getControllerClass());
        foreach (['auth.active', 'auth:sanctum', 'can:access-staff', "can:$ability,".Loan::class] as $middleware) {
            $this->assertContains($middleware, $route->gatherMiddleware());
        }

        Auth::forgetGuards();
        $this->get($path)->assertUnauthorized();
        $this->actingAs($this->borrower, 'web')->get($path)->assertForbidden();
        Auth::forgetGuards();
        $inactive = User::factory()->create(['role' => 'department_lead', 'is_active' => false]);
        $this->actingAs($inactive, 'web')->get($path)->assertUnauthorized();
        foreach ([$this->staff, User::factory()->create(['role' => 'department_lead'])] as $staff) {
            Auth::forgetGuards();
            $this->actingAs($staff, 'web')->get($path)->assertOk()->assertExactJson([]);
        }
        Http::assertNothingSent();
    }

    #[DataProvider('paths')]
    public function test_expired_session_cannot_retrieve_staff_records(string $pattern): void
    {
        Auth::forgetGuards();
        $this->withSession([Auth::guard('web')->getName() => $this->staff->id]);
        $session = app('session.store');
        $id = $session->getId();
        $session->save();
        $session->flush();
        $this->withCredentials()->withCookie(config('session.cookie'), $id);
        $this->travel(config('session.lifetime') + 1)->minutes();
        $this->get(sprintf($pattern, $this->borrower->id))->assertUnauthorized()
            ->assertExactJson(['error' => 'Authentication required']);
        Http::assertNothingSent();
    }

    #[DataProvider('paths')]
    public function test_inputs_cannot_change_query_or_expose_database_errors(string $pattern): void
    {
        $path = sprintf($pattern, $this->borrower->id);
        foreach (['borrower_id=1', 'filter[status]=all', 'search=Sam', 'page=1', 'sort=id'] as $query) {
            $this->get($path.'?'.$query)->assertStatus(400)
                ->assertExactJson(['error' => 'Unsupported resource request.']);
        }
        $this->call('GET', $path, [], [], [], [], '{}')->assertStatus(400)
            ->assertExactJson(['error' => 'Unexpected request body.']);

        DB::connection()->beforeExecuting(static function (string $sql): void {
            if (str_contains($sql, 'from `loans`')) {
                throw new QueryException('mysql', $sql, [], new PDOException('Private diagnostics'));
            }
        });
        $this->get($path)->assertStatus(500)
            ->assertExactJson(['error' => 'An internal server error occurred.']);
        Http::assertNothingSent();
    }

    public function test_borrower_paths_distinguish_missing_accounts_from_empty_or_inactive_accounts(): void
    {
        $loan = Loan::factory()->create(['borrower_id' => $this->borrower->id]);
        $this->borrower->forceFill(['is_active' => false])->save();
        Loan::factory()->create();
        foreach (['/api/loans/borrower', '/api/loans/borrower/history'] as $base) {
            foreach (['0', '-1', '01', '1e0', '1.2', 'no'] as $id) {
                $this->get("$base/$id")->assertNotFound();
            }
            foreach (['999999', '9999999999999999999999999'] as $id) {
                $this->get("$base/$id")->assertNotFound()->assertExactJson(['error' => 'User not found.']);
            }
            $this->get("$base/{$this->staff->id}")->assertOk()->assertExactJson([]);
            $this->get("$base/{$this->borrower->id}")->assertOk()
                ->assertExactJson([$loan->fresh()->getAttributes()]);
        }
    }

    public function test_database_day_sunday_cutoff_numeric_flags_order_and_privacy(): void
    {
        DB::statement("SET SESSION time_zone = '+12:00'");
        DB::statement("SET timestamp = UNIX_TIMESTAMP('2032-03-01 00:01:00')");
        try {
            // Monday at the database, Sunday in UTC. Include a tie and a leap day.
            $rows = [];
            foreach (['03-08', '02-29', '03-01', '03-07', '02-27', '02-29'] as $i => $day) {
                $rows[] = Loan::factory()->create([
                    'borrower_id' => $this->borrower->id,
                    'checkout_date' => '2032-02-25 10:00:0'.(5 - $i),
                    'due_date' => "2032-$day",
                ]);
            }
            $active = $this->get('/api/loans/active')->assertOk()->json();
            $this->assertSame(array_reverse(array_column($rows, 'id')), array_column($active, 'id'));
            $this->assertSame([1, 1, 0, 0, 1, 0], array_column($active, 'is_overdue'));
            $this->assertSame([0, 0, 1, 1, 0, 0], array_column($active, 'due_this_week'));
            $this->assertSame(['overdue', 'overdue', 'active', 'active', 'overdue', 'active'], array_column($active, 'status'));
            $this->get('/api/loans')->assertOk()->assertExactJson($active);
            $this->assertEqualsCanonicalizing([
                'id', 'equipment_id', 'borrower_id', 'equipment_name', 'asset_tag',
                'borrower_name', 'borrower_email', 'checkout_date', 'due_date',
                'return_date', 'status', 'is_overdue', 'due_this_week',
            ], array_keys($active[0]));
            $this->assertSame('2032-02-25 10:00:00', $active[0]['checkout_date']);
            $this->assertSame('2032-02-29', $active[0]['due_date']);
            $this->assertSame($this->borrower->email, $active[0]['borrower_email']);
            $this->assertSame($this->borrower->name, $active[0]['borrower_name']);
            $this->assertSame($rows[5]->equipment->asset_tag, $active[0]['asset_tag']);
            $this->assertSame($rows[5]->equipment->name, $active[0]['equipment_name']);

            $expected = [];
            foreach ([4, 1, 5] as $i) {
                $expected[] = [
                    ...$rows[$i]->fresh()->getAttributes(),
                    'equipment_name' => $rows[$i]->equipment->name,
                    'days_overdue' => $i === 4 ? 3 : 1,
                ];
            }
            $this->get('/api/loans/overdue')->assertOk()->assertExactJson($expected);
            $history = $this->get("/api/loans/borrower/history/{$this->borrower->id}")->assertOk();
            $this->assertSame(array_column($rows, 'id'), array_column($history->json(), 'id'));
        } finally {
            DB::statement('SET timestamp = 0');
            DB::statement('SET SESSION time_zone = DEFAULT');
        }
    }

    public function test_repeated_checkout_and_return_preserve_separate_history_and_clear_counts(): void
    {
        $target = "/api/loans/borrower/{$this->borrower->id}";
        $history = "/api/loans/borrower/history/{$this->borrower->id}";
        $completed = [];
        foreach (['good', 'working'] as $condition) {
            $this->postJson(self::CHECKOUT, $this->payload)->assertOk();
            $loan = Loan::whereNull('return_date')->sole();
            $this->get('/api/loans/active')->assertJsonCount(1)->assertJsonPath('0.id', $loan->id);
            $this->get($target)->assertJsonCount(1)->assertJsonPath('0.id', $loan->id);

            DB::table('loans')->where('id', $loan->id)->update([
                'checkout_date' => DB::raw('CURDATE() - INTERVAL 2 DAY'),
                'due_date' => DB::raw('CURDATE() - INTERVAL 1 DAY'),
            ]);
            $this->get('/api/loans/overdue')->assertJsonCount(1)->assertJsonPath('0.id', $loan->id);
            $this->patchJson("/api/loans/{$loan->id}/return", [
                'condition' => $condition, 'conditionNotes' => "Returned $condition",
            ])->assertOk();
            foreach ([$target, '/api/loans/active', '/api/loans/overdue'] as $path) {
                $this->get($path)->assertOk()->assertExactJson([]);
            }
            array_unshift($completed, $loan->fresh()->getAttributes());
            $this->get($history)->assertOk()->assertExactJson($completed);
            $this->get('/api/loans')->assertOk()->assertJsonCount(count($completed))->assertJsonFragment([
                'id' => $loan->id, 'status' => 'returned', 'is_overdue' => 0, 'due_this_week' => 0,
                'return_date' => $completed[0]['return_date'],
            ]);
        }
        Http::assertNothingSent();
    }

    #[DataProvider('paths')]
    public function test_reads_have_bounded_query_counts_and_leave_all_tables_intact(string $pattern): void
    {
        config(['auth_bridge.enabled' => true]);
        Loan::factory()->count(12)->create([
            'borrower_id' => $this->borrower->id,
            'checkout_date' => '2020-01-01', 'due_date' => '2020-01-02',
        ]);
        $before = [];
        foreach (['users', 'equipment', 'loans'] as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get();
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->get(sprintf($pattern, $this->borrower->id));
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        $response->assertOk()->assertJsonCount(12);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertCount(str_contains($pattern, '/borrower/') ? 2 : 1, $queries);
        foreach ($before as $table => $rows) {
            $this->assertEquals($rows, DB::table($table)->orderBy('id')->get());
        }
        Http::assertNothingSent();
    }
}
