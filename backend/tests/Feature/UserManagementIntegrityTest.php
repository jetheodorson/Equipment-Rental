<?php

namespace Tests\Feature;

use App\Models\Loan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

final class UserManagementIntegrityTest extends UserManagementTestCase
{
    public static function loanStates(): iterable
    {
        foreach (['department_lead', 'lab_staff'] as $role) {
            foreach (['active', 'overdue', 'returned'] as $state) {
                yield [$role, $state];
            }
        }
    }

    #[DataProvider('loanStates')]
    public function test_any_history_blocks_deletion_but_allows_deactivation(string $role, string $state): void
    {
        $this->staff($role);
        $target = User::factory()->create();
        $loan = Loan::factory()->create([
            'borrower_id' => $target->id,
            'checkout_date' => now()->subDays(12),
            'due_date' => now()->addDays($state === 'active' ? 3 : -3)->toDateString(),
            'return_date' => $state === 'returned' ? now()->subDays(4) : null,
            'return_condition' => $state === 'returned' ? 'good' : null,
        ])->refresh();
        $equipment = DB::table('equipment')->first();
        $path = "/api/users/{$target->id}";
        $this->deleteJson($path)->assertConflict()
            ->assertExactJson(['error' => 'User has loan history and cannot be deleted']);
        $this->putJson($path, $this->profile($target, ['is_active' => false]))->assertOk();
        $this->deleteJson($path)->assertConflict();
        $this->assertFalse($target->fresh()->is_active);
        $this->assertSame($loan->getAttributes(), $loan->fresh()->getAttributes());
        $this->assertEquals($equipment, DB::table('equipment')->first());
    }

    public static function failures(): array
    {
        return [
            ['POST', 'creating', 'Internal server error'],
            ['POST', 'created', 'Internal server error'],
            ['PUT', 'updating', 'Failed to update user'],
            ['PUT', 'updated', 'Failed to update user'],
            ['DELETE', 'deleting', 'Failed to delete user'],
            ['DELETE', 'deleted', 'Failed to delete user'],
        ];
    }

    #[DataProvider('failures')]
    public function test_cancellation_and_post_write_failures_preserve_accounts(
        string $method, string $event, string $message
    ): void {
        $this->staff();
        $target = User::factory()->create();
        $before = DB::table('users')->orderBy('id')->get()->all();
        $inTransaction = false;

        Event::listen("eloquent.{$event}: ".User::class, static function () use ($event, &$inTransaction) {
            $inTransaction = DB::transactionLevel() > 0;
            if (str_ends_with($event, 'ing')) {
                return false;
            }

            throw new RuntimeException('Private database failure details');
        });

        $path = "/api/users/{$target->id}";
        $response = match ($method) {
            'POST' => $this->postJson('/api/users', $this->creation()),
            'PUT' => $this->putJson($path, $this->profile($target, ['name' => 'Changed'])),
            'DELETE' => $this->deleteJson($path),
        };
        $response->assertStatus(500)->assertExactJson(['error' => $message]);
        $this->assertTrue($inTransaction);
        $this->assertSame(0, DB::transactionLevel());
        $this->assertEquals($before, DB::table('users')->orderBy('id')->get()->all());
    }

    public function test_fk_violation_after_history_check_is_sanitized_and_rolled_back(): void
    {
        $this->staff();
        $target = User::factory()->create();
        Event::listen('eloquent.deleting: '.User::class, static function (User $user): void {
            Loan::factory()->create(['borrower_id' => $user->id]);
        });
        $this->deleteJson("/api/users/{$target->id}")->assertConflict()
            ->assertExactJson(['error' => 'User has loan history and cannot be deleted']);
        $this->assertDatabaseHas('users', ['id' => $target->id]);
        $this->assertDatabaseCount('loans', 0);
        $this->assertDatabaseCount('equipment', 0);
    }
}
