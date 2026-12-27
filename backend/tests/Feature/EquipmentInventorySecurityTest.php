<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Equipment;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EquipmentInventorySecurityTest extends TestCase
{
    /**
     * Prepare an isolated inventory security testing environment.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertIsolatedTestDatabase();

        $this->resetIsolatedTestDatabase();

        $this->artisan('migrate', [
            '--force' => true,
        ])->assertSuccessful();

        config(['auth_bridge.enabled' => false]);

        Http::preventStrayRequests();
        Http::fake();
    }

    /**
     * Authenticate an application account for inventory testing.
     */
    private function authenticateUser(
        UserRole $role = UserRole::Borrower
    ): User {
        $user = User::factory()->create([
            'role' => $role->value,
            'is_active' => true,
        ]);

        $this->actingAs($user, 'web');

        return $user;
    }

    /**
     * Retrieve inventory using a credentialed JSON request.
     */
    private function getInventory(
        string $target = '/api/equipment',
        string $body = ''
    ): TestResponse {
        return $this->call(
            'GET',
            $target,
            [],
            [],
            [],
            [
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/json',
            ],
            $body
        );
    }

    /**
     * Provide recognized application roles.
     *
     * @return array<string, array{UserRole}>
     */
    public static function roleProvider(): array
    {
        return [
            'Borrower' => [UserRole::Borrower],
            'Lab Staff' => [UserRole::LabStaff],
            'Department Lead' => [UserRole::DepartmentLead],
        ];
    }

    /**
     * Reject unauthenticated inventory retrieval.
     */
    public function test_guests_cannot_retrieve_inventory(): void
    {
        $equipment = Equipment::factory()->create();

        $response = $this->getInventory();

        $response->assertStatus(401);


        $response->assertExactJson([
            'error' => 'Authentication required',
        ]);

        $this->assertStringNotContainsString(
            $equipment->asset_tag,
            $response->getContent()
        );

        $this->assertGuest('web');

        Http::assertNothingSent();
    }

    /**
     * Reject inactive accounts regardless of their assigned role.
     */
    #[DataProvider('roleProvider')]
    public function test_inactive_accounts_cannot_retrieve_inventory(
        UserRole $role
    ): void {
        $user = User::factory()->create([
            'role' => $role->value,
            'is_active' => false,
        ]);

        $this->actingAs($user, 'web');

        $response = $this->getInventory();

        $response->assertStatus(401);

        $response->assertExactJson([
            'error' => 'Authentication required',
        ]);

        $this->assertGuest('web');

        Http::assertNothingSent();
    }

    /**
     * Reject sessions associated with deleted application accounts
     * and remove their stale authentication credentials.
     */
    public function test_deleted_account_session_is_revoked(): void
    {
        $user = User::factory()->create();

        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');

        $sessionKey = $guard->getName();

        $this->withSession([
            $sessionKey => $user->id,
            'inventory_session_marker' => 'stale-session',
        ]);

        $user->delete();

        $response = $this->getInventory();

        $response->assertStatus(401);

        $response->assertSessionMissing($sessionKey);
        $response->assertSessionMissing('inventory_session_marker');

        $this->assertGuest('web');

        Http::assertNothingSent();
    }

    /**
     * Verify existing sessions lose inventory access immediately
     * after account deactivation.
     */
    public function test_deactivated_account_session_is_revoked(): void
    {
        $user = User::factory()->create();

        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');

        $sessionKey = $guard->getName();

        $this->withSession([
            $sessionKey => $user->id,
            'inventory_session_marker' => 'inactive-session',
        ]);

        DB::table('users')
            ->where('id', $user->id)
            ->update(['is_active' => false]);

        $response = $this->getInventory();

        $response->assertStatus(401);

        $response->assertSessionMissing($sessionKey);
        $response->assertSessionMissing('inventory_session_marker');

        $this->assertGuest('web');

        Http::assertNothingSent();
    }

    /**
     * Provide unsupported application roles without inserting
     * invalid values into the MySQL role column.
     *
     * @return array<string, array{string}>
     */
    public static function invalidRoleProvider(): array
    {
        return [
            'legacy administrator' => ['admin'],
            'legacy staff' => ['staff'],
            'unknown role' => ['unknown'],
            'empty role' => [''],
            'incorrect capitalization' => ['BORROWER'],
        ];
    }

    /**
     * Reject authenticated accounts with unrecognized roles.
     */
    #[DataProvider('invalidRoleProvider')]
    public function test_unrecognized_roles_cannot_retrieve_inventory(
        string $role
    ): void {
        $user = User::factory()->make([
            'id' => 42,
            'role' => $role,
            'is_active' => true,
        ]);

        $this->actingAs($user, 'web');

        $response = $this->getInventory();

        $response->assertStatus(403);

        $response->assertExactJson([
            'error' => 'Unrecognized role',
        ]);

        Http::assertNothingSent();
    }

    /**
     * Verify the native controller enforces EquipmentPolicy
     * independently of successful authentication.
     */
    public function test_inventory_enforces_view_any_authorization(): void
    {
        $this->authenticateUser();

        Equipment::factory()->create();

        Gate::before(
            static function (User $user, string $ability): ?bool {
                return $ability === 'viewAny' ? false : null;
            }
        );

        $response = $this->getInventory();

        $response->assertStatus(403);

        Http::assertNothingSent();
    }

    /**
     * Verify inventory responses never expose borrower identities,
     * credentials, related loans, or internal availability attributes.
     */
    #[DataProvider('roleProvider')]
    public function test_inventory_protects_sensitive_information(
        UserRole $role
    ): void {
        $this->authenticateUser($role);

        $borrower = User::factory()->create([
            'name' => 'Private Inventory Borrower',
            'email' => 'private-inventory@example.com',
            'role' => 'borrower',
        ]);

        $equipment = Equipment::factory()->create([
            'name' => 'Security Test Camera',
            'asset_tag' => 'SEC-001',
            'status' => 'available',
        ]);

        Loan::factory()->create([
            'equipment_id' => $equipment->id,
            'borrower_id' => $borrower->id,
            'return_date' => null,
        ]);

        $response = $this->getInventory();

        $response->assertOk();

        $response->assertJsonCount(1);

        $response->assertJsonPath('0.status', 'checked_out');

        $item = $response->json('0');

        $this->assertEqualsCanonicalizing(
            [
                'id',
                'name',
                'asset_tag',
                'description',
                'location',
                'status',
                'equipment_condition',
                'created_at',
                'updated_at',
            ],
            array_keys($item)
        );

        foreach ([
            'borrower',
            'borrower_id',
            'borrower_name',
            'borrower_email',
            'user',
            'user_id',
            'email',
            'password',
            'password_hash',
            'role',
            'is_active',
            'loan',
            'loans',
            'loan_id',
            'active_equipment_id',
            'has_active_loan',
            'checkout_date',
            'due_date',
            'return_date',
            'return_condition',
            'return_condition_notes',
        ] as $attribute) {
            $this->assertArrayNotHasKey($attribute, $item);
        }

        foreach ([
            $borrower->name,
            $borrower->email,
            $borrower->password_hash,
        ] as $sensitiveValue) {
            $this->assertStringNotContainsString(
                $sensitiveValue,
                $response->getContent()
            );
        }

        Http::assertNothingSent();
    }

    /**
     * Verify completed loan information remains private.
     */
    public function test_inventory_excludes_historical_loan_details(): void
    {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create();

        $borrower = User::factory()->create();

        Loan::factory()->create([
            'equipment_id' => $equipment->id,
            'borrower_id' => $borrower->id,
            'checkout_date' => now()->subDays(14)->startOfSecond(),
            'due_date' => now()->subDays(7)->toDateString(),
            'return_date' => now()->subDays(8)->startOfSecond(),
            'return_condition' => 'good',
            'return_condition_notes' => 'Confidential return inspection notes',
        ]);

        $response = $this->getInventory();

        $response->assertOk();

        $response->assertJsonPath('0.status', 'available');

        $this->assertStringNotContainsString(
            'Confidential return inspection notes',
            $response->getContent()
        );

        $this->assertStringNotContainsString(
            $borrower->email,
            $response->getContent()
        );

        Http::assertNothingSent();
    }

    /**
     * Provide unsupported inventory query parameters.
     *
     * @return array<string, array{string}>
     */
    public static function invalidQueryProvider(): array
    {
        return [
            'pagination' => ['?page=2'],
            'search' => ['?search=camera'],
            'status filter' => ['?status=available'],
            'condition filter' => ['?condition=good'],
            'sorting' => ['?sort=name'],
            'equipment identifier' => ['?id=1'],
            'relationship inclusion' => ['?include=loans'],
            'borrower identifier' => ['?borrower_id=1'],
            'multiple parameters' => ['?page=1&sort=name'],
        ];
    }

    /**
     * Preserve the existing restriction against server-side
     * filtering and unsupported inventory query parameters.
     */
    #[DataProvider('invalidQueryProvider')]
    public function test_unsupported_query_parameters_are_rejected(
        string $query
    ): void {
        $this->authenticateUser();

        $response = $this->getInventory('/api/equipment'.$query);

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'Unsupported resource request.',
        ]);

        Http::assertNothingSent();
    }

    /**
     * Provide unexpected request bodies for read-only inventory.
     *
     * @return array<string, array{string}>
     */
    public static function invalidBodyProvider(): array
    {
        return [
            'empty JSON object' => ['{}'],
            'empty JSON array' => ['[]'],
            'equipment payload' => ['{"name":"Camera"}'],
            'malformed JSON' => ['{"name":'],
            'plaintext body' => ['unexpected'],
        ];
    }

    /**
     * Reject GET requests containing unexpected request bodies.
     */
    #[DataProvider('invalidBodyProvider')]
    public function test_inventory_request_bodies_are_rejected(
        string $body
    ): void {
        $this->authenticateUser();

        $response = $this->getInventory('/api/equipment', $body);

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'Unexpected request body.',
        ]);

        Http::assertNothingSent();
    }

    /**
     * Verify an attempted POST-to-GET method override cannot
     * bypass staff-only equipment creation authorization.
     *
     * Symfony ignores GET method overrides and preserves
     * the original POST request method.
     */
    public function test_method_override_cannot_bypass_equipment_authorization(): void
    {
        $this->authenticateUser();

        $response = $this->call(
            'POST',
            '/api/equipment',
            [],
            [],
            [],
            [
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_HTTP_METHOD_OVERRIDE' => 'GET',
            ],
            ''
        );

        $response->assertStatus(403);

        $this->assertDatabaseCount('equipment', 0);

        Http::assertNothingSent();
    }

    /**
     * Preserve the existing collection-only retrieval contract.
     * React resolves individual equipment from the inventory array.
     */
    public function test_unregistered_individual_inventory_get_is_rejected(): void
    {
        $this->authenticateUser();

        $response = $this->getInventory('/api/equipment/999999');

        $response->assertStatus(405);

        Http::assertNothingSent();
    }

    /**
     * Reject invalid equipment resource identifiers.
     */
    public function test_invalid_equipment_identifier_is_rejected(): void
    {
        $this->authenticateUser();

        $response = $this->getInventory('/api/equipment/invalid');

        $response->assertStatus(404);

        Http::assertNothingSent();
    }

    /**
     * Verify database failures return sanitized JSON without
     * exposing database credentials, queries, or diagnostics.
     */
    public function test_inventory_database_failures_are_sanitized(): void
    {
        $this->authenticateUser();

        DB::connection()->beforeExecuting(
            static function (string $query): void {
                if (
                    preg_match(
                        '/\bfrom\s+[`"]?equipment[`"]?/i',
                        $query
                    ) === 1
                ) {
                    throw new QueryException(
                        'mysql',
                        $query,
                        [],
                        new PDOException(
                            'Sensitive inventory database diagnostics'
                        )
                    );
                }
            }
        );

        $response = $this->getInventory();

        $response->assertStatus(500);

        $response->assertExactJson([
            'error' => 'Failed to retrieve equipment',
        ]);

        foreach ([
            'Sensitive inventory database diagnostics',
            'SQLSTATE',
            'select ',
            'active_equipment_id',
            'equipment_rental_test',
            'laravel_test_password',
            'QueryException',
            'PDOException',
        ] as $diagnostic) {
            $this->assertStringNotContainsString(
                $diagnostic,
                $response->getContent()
            );
        }

        Http::assertNothingSent();
    }
}
