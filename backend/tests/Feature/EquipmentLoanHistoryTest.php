<?php

namespace Tests\Feature;

use App\Models\Loan;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;

final class EquipmentLoanHistoryTest extends EquipmentCheckoutTestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = "/api/equipment/{$this->item->id}/history";
        // Use a bodyless GET, as sent by the React client.
        $this->withHeader('Accept', 'application/json');
    }

    public function test_guests_inactive_and_unknown_roles_cannot_read_history(): void
    {
        $route = Route::getRoutes()->match(Request::create($this->path));
        foreach (['auth.active', 'auth:sanctum', 'can:access-staff', 'can:viewAny,'.Loan::class] as $guard) {
            $this->assertContains($guard, $route->gatherMiddleware());
        }

        Auth::forgetGuards();
        $this->get($this->path)->assertUnauthorized()->assertExactJson(['error' => 'Authentication required']);
        $this->staff->forceFill(['is_active' => false])->save();
        $this->actingAs($this->staff, 'web')->get($this->path)->assertUnauthorized();
        $this->staff->forceFill(['is_active' => true, 'role' => 'unknown']);
        $this->actingAs($this->staff, 'web')->get($this->path)->assertForbidden()
            ->assertExactJson(['error' => 'Unrecognized role']);
        Http::assertNothingSent();
    }

    public function test_expired_staff_session_is_rejected(): void
    {
        Auth::forgetGuards();
        $this->withSession([Auth::guard('web')->getName() => $this->staff->id]);
        $session = app('session.store');
        $id = $session->getId();
        $session->save();
        $session->flush();
        $this->withCredentials()->withCookie(config('session.cookie'), $id);
        $this->travel(config('session.lifetime') + 1)->minutes();
        $this->get($this->path)->assertUnauthorized()->assertExactJson(['error' => 'Authentication required']);
        Http::assertNothingSent();
    }

    public function test_even_the_current_borrower_is_denied_before_item_lookup(): void
    {
        $this->postJson(self::CHECKOUT, $this->payload)->assertOk();
        Auth::forgetGuards();
        $this->actingAs($this->borrower, 'web');
        DB::connection()->beforeExecuting(function (string $sql): void {
            $this->assertStringNotContainsString('from `equipment', $sql);
            $this->assertStringNotContainsString('from `loans', $sql);
        });
        foreach ([$this->path, '/api/equipment/999999/history', $this->path.'?role=lab_staff'] as $url) {
            $this->get($url)->assertForbidden();
        }
        Http::assertNothingSent();
    }

    public static function historyPermissions(): array
    {
        return [
            'collection' => ['viewAny', 0],
            'equipment' => ['viewHistory', 1],
        ];
    }

    #[DataProvider('historyPermissions')]
    public function test_policy_denial_stops_before_the_history_read(string $permission, int $reads): void
    {
        Gate::before(function (User $user, string $ability, array $arguments) use ($permission) {
            if ($ability !== $permission) {
                return null;
            }

            if ($ability === 'viewHistory') {
                $this->assertTrue($this->item->is($arguments[0]));
            } else {
                $this->assertSame(Loan::class, $arguments[0]);
            }

            return false;
        });

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $this->get($this->path)->assertForbidden();
            $this->assertCount($reads, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
        Http::assertNothingSent();
    }

    public static function staffRoles(): array
    {
        return [['lab_staff'], ['department_lead']];
    }

    #[DataProvider('staffRoles')]
    public function test_staff_can_distinguish_an_empty_history_from_missing_equipment(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]), 'web');
        Loan::factory()->create();
        $this->get($this->path)->assertOk()->assertExactJson([]);
        foreach (['999999', '2147483648', '999999999999999999999999'] as $id) {
            $this->get("/api/equipment/$id/history")->assertNotFound()
                ->assertExactJson(['error' => 'Equipment not found.']);
        }
        Http::assertNothingSent();
    }

    public function test_malformed_ids_and_unsupported_inputs_cannot_select_other_records(): void
    {
        foreach (['0', '01', '-1', '1.0', '1e0', 'a', '1%20', '1%2F2'] as $id) {
            $this->get("/api/equipment/$id/history")->assertNotFound();
        }
        foreach (['equipment_id=2', 'borrower_id=1', 'filter[status]=active', 'page=1', 'sort=id'] as $query) {
            $this->get($this->path.'?'.$query)->assertStatus(400)
                ->assertExactJson(['error' => 'Unsupported resource request.']);
        }
        $this->call('GET', $this->path, [], [], [], [], '{"id":2}')->assertStatus(400)
            ->assertExactJson(['error' => 'Unexpected request body.']);
        $this->postJson($this->path, [], ['X-HTTP-Method-Override' => 'GET'])->assertStatus(405);
        Http::assertNothingSent();
    }

    #[DataProvider('staffRoles')]
    public function test_exact_private_projection_is_isolated_and_ordered_for_both_roles(string $role): void
    {
        config(['auth_bridge.enabled' => true]);
        $this->actingAs(User::factory()->create(['role' => $role]), 'web');
        $other = User::factory()->create(['name' => 'José']);
        Loan::factory()->create(['borrower_id' => $this->borrower->id]);
        $expected = [];
        // The last insert is the earliest checkout. Equal timestamps use descending IDs.
        foreach (['02-29', '02-29', '03-01', '02-28'] as $index => $day) {
            $active = $index === 2;
            $user = $index === 0 ? $other : $this->borrower;
            $attributes = [
                'equipment_id' => $this->item->id,
                'borrower_id' => $user->id,
                'checkout_date' => "2024-$day 23:59:59",
                'due_date' => '2024-03-02',
                'return_date' => $active ? null : '2024-03-01 00:00:01',
                'return_condition' => $active ? null : 'good',
            ];
            $loan = Loan::factory()->create($attributes + [
                'return_condition_notes' => $active ? null : 'Private note',
            ]);
            $expected[] = $attributes + [
                'id' => $loan->id, 'borrower_name' => $user->name,
                'status' => $active ? 'active' : 'returned',
            ];
        }

        $response = $this->get($this->path)->assertOk()
            ->assertExactJson([$expected[2], $expected[1], $expected[0], $expected[3]]);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        Http::assertNothingSent();
    }

    public function test_checkouts_returns_and_permitted_edits_preserve_individual_records(): void
    {
        $ids = [];
        foreach (['good', 'working'] as $condition) {
            $this->postJson(self::CHECKOUT, $this->payload)->assertOk();
            $loan = Loan::whereNull('return_date')->sole();
            array_unshift($ids, $loan->id);
            $active = $this->get($this->path)->assertOk()->assertJsonPath('0.status', 'active')
                ->assertJsonPath('0.return_date', null);
            $this->assertSame($ids, array_column($active->json(), 'id'));
            $this->patchJson("/api/loans/{$loan->id}/return", ['condition' => $condition])->assertOk();
            $this->get($this->path)->assertOk()->assertJsonCount(count($ids))
                ->assertJsonPath('0.id', $loan->id)->assertJsonPath('0.status', 'returned')
                ->assertJsonPath('0.return_date', $loan->fresh()->getRawOriginal('return_date'))
                ->assertJsonPath('0.return_condition', $condition);
        }

        $this->putJson("/api/users/{$this->borrower->id}", [
            'name' => 'Sam Revised', 'email' => $this->borrower->email, 'role' => 'borrower', 'is_active' => 0,
        ])->assertOk();
        $this->putJson("/api/equipment/{$this->item->id}", [
            'name' => 'Revised camera', 'asset_tag' => 'CAM-03', 'location' => 'Storage',
            'status' => 'retired', 'equipment_condition' => 'good',
        ])->assertOk();
        $history = $this->get($this->path)->assertOk()->assertJsonCount(2)->json();
        $this->assertSame($ids, array_column($history, 'id'));
        $this->assertSame(['Sam Revised', 'Sam Revised'], array_column($history, 'borrower_name'));
        Http::assertNothingSent();
    }

    public function test_large_history_uses_two_reads_and_leaves_all_three_tables_unchanged(): void
    {
        Loan::factory()->count(15)->create([
            'equipment_id' => $this->item->id,
            'checkout_date' => '2024-02-28 11:00:00', 'due_date' => '2024-03-01',
            'return_date' => '2024-02-29 10:00:00', 'return_condition' => 'good',
        ]);
        $before = [];
        foreach (['users', 'equipment', 'loans'] as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get();
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $this->get($this->path)->assertOk()->assertJsonCount(15);
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        $this->assertCount(2, $queries);
        foreach ($before as $table => $rows) {
            $this->assertEquals($rows, DB::table($table)->orderBy('id')->get());
        }
        Http::assertNothingSent();
    }

    public static function lookups(): array
    {
        return [['equipment'], ['loans']];
    }

    #[DataProvider('lookups')]
    public function test_database_errors_are_sanitized(string $table): void
    {
        DB::connection()->beforeExecuting(static function (string $sql) use ($table): void {
            if (str_contains($sql, "from `{$table}`")) {
                throw new QueryException('mysql', $sql, [], new PDOException('Private diagnostics'));
            }
        });
        $this->get($this->path)->assertStatus(500)
            ->assertExactJson(['error' => 'An internal server error occurred.']);
        Http::assertNothingSent();
    }
}
