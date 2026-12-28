<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;

final class UserManagementConcurrencyTest extends UserManagementTestCase
{
    use RunsConcurrentManagementTransactions;

    public static function targetWrites(): array
    {
        return [['PUT'], ['DELETE']];
    }

    #[DataProvider('targetWrites')]
    public function test_staff_cannot_manage_a_concurrently_promoted_target(string $method): void
    {
        $this->staff();
        $target = User::factory()->create();
        $this->runConcurrentTransaction([
            [
                'sql' => 'UPDATE users SET role = ? WHERE id = ?',
                'bindings' => ['lab_staff', $target->id],
            ],
        ], fn () => $this->json($method, "/api/users/{$target->id}", $this->profile($target, [
            'name' => 'Unapproved change',
        ])), 'user_lock')->assertForbidden()
            ->assertExactJson(['error' => 'Only department leads can manage staff accounts']);

        $this->assertDatabaseHas('users', [
            'id' => $target->id, 'name' => $target->name, 'role' => 'lab_staff',
        ]);
    }

    public function test_concurrent_actor_demotion_prevents_privileged_creation(): void
    {
        $actor = $this->staff('department_lead');
        $data = ['role' => 'department_lead'] + $this->creation();
        $this->runConcurrentTransaction([
            [
                'sql' => 'UPDATE users SET role = ? WHERE id = ?',
                'bindings' => ['lab_staff', $actor->id],
            ],
        ], fn () => $this->postJson('/api/users', $data), 'user_lock')->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => $data['email']]);
    }

    public function test_committed_checkout_blocks_a_waiting_deletion(): void
    {
        $this->staff();
        $target = User::factory()->create();
        $item = Equipment::factory()->create(['status' => 'available']);
        $this->runConcurrentTransaction(
            $this->checkoutStatements($item, $target),
            fn () => $this->deleteJson("/api/users/{$target->id}"),
            'user_lock'
        )->assertConflict();
        $this->assertDatabaseHas('loans', ['borrower_id' => $target->id, 'equipment_id' => $item->id]);
        $this->assertDatabaseHas('users', ['id' => $target->id]);
    }

    public function test_concurrent_registration_uses_database_uniqueness(): void
    {
        $this->staff();
        $data = $this->creation();
        $this->runConcurrentTransaction([
            [
                'sql' => 'INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)',
                'bindings' => ['First writer', $data['email'], 'disabled-test-credential', 'borrower'],
            ],
        ], fn () => $this->postJson('/api/users', $data), 'user_insert')
            ->assertConflict()->assertExactJson(['error' => 'Email already exists']);
        $this->assertDatabaseHas('users', ['name' => 'First writer', 'email' => $data['email']]);
        $this->assertDatabaseCount('users', 2);
    }
}
