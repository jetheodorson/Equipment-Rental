<?php

namespace Tests\Bridge;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

class UserBridgeIntegrationTest extends BridgeTestCase
{
    private array $createdEmails = [];

    public function test_native_account_changes_control_bridged_checkout_options(): void
    {
        $this->authenticateUser('department_lead');
        $data = $this->userPayload('borrower');
        $id = $this->postJson('/api/users', $data)->assertCreated()->json('userId');
        unset($data['password']);

        foreach ([['borrower', true], ['borrower', false], ['lab_staff', true], ['borrower', true]] as [$role, $active]) {
            $data['role'] = $role;
            $data['is_active'] = $active;
            $this->putJson("/api/users/{$id}", $data)->assertOk();
            $options = $this->call('GET', '/api/loans/checkout-options', [], [], [],
                ['HTTP_ACCEPT' => 'application/json'], '')->assertOk();
            $this->assertSame(
                $active && $role === 'borrower',
                in_array($id, array_column($options->json('borrowers'), 'id'), true)
            );
        }

        $this->deleteJson("/api/users/{$id}")->assertOk();
        $options = $this->call('GET', '/api/loans/checkout-options', [], [], [],
            ['HTTP_ACCEPT' => 'application/json'], '')->assertOk();
        $this->assertNotContains($id, array_column($options->json('borrowers'), 'id'));
    }

    protected function tearDown(): void
    {
        try {
            if ($this->createdEmails !== []) {
                $this->assertIsolatedBridgeDatabase();

                DB::table('users')
                    ->whereIn('email', $this->createdEmails)
                    ->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    private function generateEmail(): string
    {
        $email = 'bridge-'.bin2hex(random_bytes(12)).'@example.com';

        $this->createdEmails[] = $email;

        return $email;
    }

    private function createUser(string $role): User
    {
        return User::factory()->create([
            'email' => $this->generateEmail(),
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function authenticateUser(string $role): User
    {
        $user = $this->createUser($role);

        $this->actingAs($user, 'web');

        return $user;
    }

    private function userPayload(string $role): array
    {
        return [
            'name' => 'Bridge Integration User',
            'email' => $this->generateEmail(),
            'password' => bin2hex(random_bytes(16)),
            'role' => $role,
        ];
    }

    /**
     * Verify every combination of acting and target account roles.
     */
    public static function permissionProvider(): array
    {
        return [
            'borrower manages borrower' => [
                'borrower', 'borrower', false,
            ],
            'borrower manages staff' => [
                'borrower', 'lab_staff', false,
            ],
            'borrower manages lead' => [
                'borrower', 'department_lead', false,
            ],
            'staff manages borrower' => [
                'lab_staff', 'borrower', true,
            ],
            'staff manages staff' => [
                'lab_staff', 'lab_staff', false,
            ],
            'staff manages lead' => [
                'lab_staff', 'department_lead', false,
            ],
            'lead manages borrower' => [
                'department_lead', 'borrower', true,
            ],
            'lead manages staff' => [
                'department_lead', 'lab_staff', true,
            ],
            'lead manages lead' => [
                'department_lead', 'department_lead', true,
            ],
        ];
    }

    #[DataProvider('permissionProvider')]
    public function test_user_creation_permissions(
        string $actorRole,
        string $targetRole,
        bool $allowed
    ): void {
        $this->authenticateUser($actorRole);

        $payload = $this->userPayload($targetRole);

        $response = $this->postJson('/api/users', $payload);

        if (! $allowed) {
            $response->assertForbidden();

            $this->assertDatabaseMissing('users', [
                'email' => $payload['email'],
            ]);

            return;
        }

        $response->assertCreated();

        $response->assertJson([
            'message' => 'User created successfully',
        ]);

        $this->assertIsInt($response->json('userId'));

        $this->assertDatabaseHas('users', [
            'id' => $response->json('userId'),
            'name' => $payload['name'],
            'email' => $payload['email'],
            'role' => $targetRole,
            'is_active' => 1,
        ]);

        $record = DB::table('users')
            ->where('id', $response->json('userId'))
            ->first();

        $this->assertNotNull($record);

        $this->assertNotSame(
            $payload['password'],
            $record->password_hash
        );

        $this->assertStringNotContainsString(
            $payload['password'],
            $response->getContent()
        );

        $this->assertStringNotContainsString(
            $record->password_hash,
            $response->getContent()
        );
    }

    #[DataProvider('permissionProvider')]
    public function test_user_update_permissions(
        string $actorRole,
        string $targetRole,
        bool $allowed
    ): void {
        $this->authenticateUser($actorRole);

        $target = $this->createUser($targetRole);

        $before = DB::table('users')
            ->where('id', $target->id)
            ->first();

        $payload = [
            'name' => 'Updated Integration User',
            'email' => $this->generateEmail(),
            'role' => $targetRole,
            'is_active' => false,
        ];

        $response = $this->putJson(
            "/api/users/{$target->id}",
            $payload
        );

        $after = DB::table('users')
            ->where('id', $target->id)
            ->first();

        if (! $allowed) {
            $response->assertForbidden();

            $this->assertEquals($before, $after);

            return;
        }

        $response->assertOk();

        $response->assertExactJson([
            'message' => 'User updated successfully',
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'name' => $payload['name'],
            'email' => $payload['email'],
            'role' => $targetRole,
            'is_active' => 0,
        ]);

        $this->assertSame(
            $before->password_hash,
            $after->password_hash
        );
    }

    #[DataProvider('permissionProvider')]
    public function test_user_deletion_permissions(
        string $actorRole,
        string $targetRole,
        bool $allowed
    ): void {
        $this->authenticateUser($actorRole);

        $target = $this->createUser($targetRole);

        $response = $this->deleteJson(
            "/api/users/{$target->id}"
        );

        if (! $allowed) {
            $response->assertForbidden();

            $this->assertDatabaseHas('users', [
                'id' => $target->id,
                'role' => $targetRole,
            ]);

            return;
        }

        $response->assertOk();

        $response->assertExactJson([
            'message' => 'User deleted successfully',
        ]);

        $this->assertDatabaseMissing('users', [
            'id' => $target->id,
        ]);
    }

    public static function selfDeletionProvider(): array
    {
        return [
            'Borrower' => ['borrower'],
            'Lab Staff' => ['lab_staff'],
            'Department Lead' => ['department_lead'],
        ];
    }

    #[DataProvider('selfDeletionProvider')]
    public function test_self_deletion_is_prohibited(string $role): void
    {
        $user = $this->authenticateUser($role);

        $this->deleteJson("/api/users/{$user->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'role' => $role,
        ]);
    }

    public static function privilegedRoleProvider(): array
    {
        return [
            'Lab Staff' => ['lab_staff'],
            'Department Lead' => ['department_lead'],
        ];
    }

    #[DataProvider('privilegedRoleProvider')]
    public function test_lab_staff_cannot_promote_borrowers(
        string $role
    ): void {
        $this->authenticateUser('lab_staff');

        $target = $this->createUser('borrower');

        $this->putJson("/api/users/{$target->id}", [
            'name' => $target->name,
            'email' => $target->email,
            'role' => $role,
            'is_active' => true,
        ])->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'role' => 'borrower',
        ]);
    }

    #[DataProvider('privilegedRoleProvider')]
    public function test_lab_staff_cannot_demote_privileged_accounts(
        string $role
    ): void {
        $this->authenticateUser('lab_staff');

        $target = $this->createUser($role);

        $this->putJson("/api/users/{$target->id}", [
            'name' => $target->name,
            'email' => $target->email,
            'role' => 'borrower',
            'is_active' => true,
        ])->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'role' => $role,
        ]);
    }

    #[DataProvider('privilegedRoleProvider')]
    public function test_department_leads_can_promote_borrowers(
        string $role
    ): void {
        $this->authenticateUser('department_lead');

        $target = $this->createUser('borrower');

        $this->putJson("/api/users/{$target->id}", [
            'name' => $target->name,
            'email' => $target->email,
            'role' => $role,
            'is_active' => true,
        ])->assertOk();

        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'role' => $role,
        ]);
    }

    public function test_duplicate_email_addresses_are_rejected(): void
    {
        $this->authenticateUser('department_lead');

        $existing = $this->createUser('borrower');

        $payload = $this->userPayload('borrower');
        $payload['email'] = $existing->email;

        $response = $this->postJson('/api/users', $payload);

        $response->assertStatus(409);

        $response->assertExactJson([
            'error' => 'Email already exists',
        ]);

        $this->assertSame(
            1,
            DB::table('users')
                ->where('email', $existing->email)
                ->count()
        );
    }

    public function test_unrecognized_roles_are_rejected(): void
    {
        $this->authenticateUser('department_lead');

        $payload = $this->userPayload('admin');

        $response = $this->postJson('/api/users', $payload);

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'Invalid user data',
        ]);

        $this->assertDatabaseMissing('users', [
            'email' => $payload['email'],
        ]);
    }

    public function test_user_listing_excludes_password_credentials(): void
    {
        $this->authenticateUser('department_lead');

        $target = $this->createUser('borrower');

        $response = $this->call(
            'GET',
            '/api/users',
            [],
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
            ''
        );

        $response->assertOk();

        $response->assertJsonFragment([
            'email' => $target->email,
        ]);

        foreach ($response->json() as $user) {
            $this->assertArrayNotHasKey('password', $user);
            $this->assertArrayNotHasKey('password_hash', $user);
        }
    }
}
