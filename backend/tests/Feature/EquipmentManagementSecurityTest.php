<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Equipment;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

class EquipmentManagementSecurityTest extends EquipmentManagementTestCase
{
    /**
     * Provide all native equipment management operations
     * and their corresponding authorization abilities.
     *
     * @return array<string, array{string, string}>
     */
    public static function operationProvider(): array
    {
        return [
            'Create equipment' => ['POST', 'create'],
            'Update equipment' => ['PUT', 'update'],
            'Delete equipment' => ['DELETE', 'delete'],
        ];
    }

    /**
     * Execute an equipment management operation using a valid
     * request payload and an existing equipment identifier.
     */
    private function managementRequest(
        string $method,
        Equipment $equipment
    ): TestResponse {
        return match ($method) {
            'POST' => $this->createEquipment(
                $this->equipmentPayload()
            ),
            'PUT' => $this->updateEquipment(
                $equipment->id,
                $this->equipmentPayload()
            ),
            'DELETE' => $this->deleteEquipment($equipment->id),
        };
    }

    /**
     * Capture the complete equipment database state before
     * attempting an unauthorized management operation.
     *
     * @return array<int, array<string, mixed>>
     */
    private function equipmentSnapshot(): array
    {
        return DB::table('equipment')
            ->orderBy('id')
            ->get()
            ->map(static fn (object $row): array => (array) $row)
            ->all();
    }

    /**
     * Verify rejected operations preserve all equipment records
     * and do not communicate with Express.
     *
     * @param array<int, array<string, mixed>> $snapshot
     */
    private function assertManagementRejected(array $snapshot): void
    {
        $this->assertSame(
            $snapshot,
            $this->equipmentSnapshot()
        );

        $this->assertDatabaseCount('loans', 0);

        Http::assertNothingSent();
    }

    /**
     * Reject unauthenticated equipment management requests.
     */
    #[DataProvider('operationProvider')]
    public function test_guests_cannot_manage_equipment(
        string $method,
        string $ability
    ): void {
        $equipment = Equipment::factory()->create();

        $snapshot = $this->equipmentSnapshot();

        $response = $this->managementRequest($method, $equipment);

        $response->assertStatus(401);

        $response->assertExactJson([
            'error' => 'Authentication required',
        ]);

        $this->assertGuest('web');

        $this->assertManagementRejected($snapshot);
    }

    /**
     * Reject inactive staff accounts regardless of their
     * normally authorized equipment management permissions.
     */
    #[DataProvider('operationProvider')]
    public function test_inactive_staff_cannot_manage_equipment(
        string $method,
        string $ability
    ): void {
        $user = User::factory()->create([
            'role' => UserRole::LabStaff->value,
            'is_active' => false,
        ]);

        $this->actingAs($user, 'web');

        $equipment = Equipment::factory()->create();

        $snapshot = $this->equipmentSnapshot();

        $response = $this->managementRequest($method, $equipment);

        $response->assertStatus(401);

        $response->assertExactJson([
            'error' => 'Authentication required',
        ]);

        $this->assertGuest('web');

        $this->assertManagementRejected($snapshot);
    }

    /**
     * Revoke existing sessions belonging to deleted staff accounts
     * before processing equipment management requests.
     */
    #[DataProvider('operationProvider')]
    public function test_deleted_staff_sessions_are_revoked(
        string $method,
        string $ability
    ): void {
        $user = User::factory()->create([
            'role' => UserRole::LabStaff->value,
            'is_active' => true,
        ]);

        $equipment = Equipment::factory()->create();

        $snapshot = $this->equipmentSnapshot();

        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');

        $sessionKey = $guard->getName();

        $this->withSession([
            $sessionKey => $user->id,
            'management_session_marker' => 'deleted-account',
        ]);

        $user->delete();

        $response = $this->managementRequest($method, $equipment);

        $response->assertStatus(401);

        $response->assertExactJson([
            'error' => 'Authentication required',
        ]);

        $response->assertSessionMissing($sessionKey);
        $response->assertSessionMissing('management_session_marker');

        $this->assertGuest('web');

        $this->assertManagementRejected($snapshot);
    }

    /**
     * Revoke existing Department Lead sessions immediately
     * after account deactivation.
     */
    #[DataProvider('operationProvider')]
    public function test_deactivated_staff_sessions_are_revoked(
        string $method,
        string $ability
    ): void {
        $user = User::factory()->create([
            'role' => UserRole::DepartmentLead->value,
            'is_active' => true,
        ]);

        $equipment = Equipment::factory()->create();

        $snapshot = $this->equipmentSnapshot();

        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');

        $sessionKey = $guard->getName();

        $this->withSession([
            $sessionKey => $user->id,
            'management_session_marker' => 'deactivated-account',
        ]);

        DB::table('users')
            ->where('id', $user->id)
            ->update(['is_active' => false]);

        $response = $this->managementRequest($method, $equipment);

        $response->assertStatus(401);

        $response->assertExactJson([
            'error' => 'Authentication required',
        ]);

        $response->assertSessionMissing($sessionKey);
        $response->assertSessionMissing('management_session_marker');

        $this->assertGuest('web');

        $this->assertManagementRejected($snapshot);
    }

    /**
     * Reject unrecognized roles without inserting unsupported
     * role values into the MySQL enum column.
     */
    #[DataProvider('operationProvider')]
    public function test_unrecognized_roles_cannot_manage_equipment(
        string $method,
        string $ability
    ): void {
        $user = User::factory()->make([
            'id' => 42,
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($user, 'web');

        $equipment = Equipment::factory()->create();

        $snapshot = $this->equipmentSnapshot();

        $response = $this->managementRequest($method, $equipment);

        $response->assertStatus(403);

        $response->assertExactJson([
            'error' => 'Unrecognized role',
        ]);

        $this->assertManagementRejected($snapshot);
    }

    /**
     * Verify borrowers cannot bypass React permission restrictions
     * by submitting direct equipment management API requests.
     */
    #[DataProvider('operationProvider')]
    public function test_borrowers_cannot_manage_equipment(
        string $method,
        string $ability
    ): void {
        $this->authenticateUser(UserRole::Borrower);

        $equipment = Equipment::factory()->create();

        $snapshot = $this->equipmentSnapshot();

        $response = $this->managementRequest($method, $equipment);

        $response->assertForbidden();

        $this->assertManagementRejected($snapshot);
    }

    /**
     * Verify operation-specific equipment authorization remains
     * enforced independently of successful staff authorization.
     */
    #[DataProvider('operationProvider')]
    public function test_equipment_policy_denial_prevents_management(
        string $method,
        string $ability
    ): void {
        $this->authenticateUser(UserRole::DepartmentLead);

        $equipment = Equipment::factory()->create();

        $snapshot = $this->equipmentSnapshot();

        Gate::before(
            static function (
                User $user,
                string $requestedAbility
            ) use ($ability): ?bool {
                return $requestedAbility === $ability ? false : null;
            }
        );

        $response = $this->managementRequest($method, $equipment);

        $response->assertForbidden();

        $this->assertManagementRejected($snapshot);
    }

    /**
     * Enable actual CSRF middleware verification during PHPUnit
     * execution without changing application configuration.
     */
    private function enableCsrfVerification(): void
    {
        $this->app->bind(
            PreventRequestForgery::class,
            function ($app) {
                return new class(
                    $app,
                    $app->make('encrypter')
                ) extends PreventRequestForgery {
                    protected function runningUnitTests(): bool
                    {
                        return false;
                    }
                };
            }
        );
    }

    /**
     * Submit an equipment management request with explicitly
     * controlled CSRF headers and React-compatible request bodies.
     *
     * @param array<string, string> $headers
     */
    private function csrfManagementRequest(
        string $method,
        Equipment $equipment,
        array $headers = []
    ): TestResponse {
        $target = $method === 'POST'
            ? '/api/equipment'
            : "/api/equipment/{$equipment->id}";

        $server = [
            'HTTP_ACCEPT' => 'application/json',
            ...$headers,
        ];

        $body = '';

        if ($method !== 'DELETE') {
            $server['CONTENT_TYPE'] = 'application/json';

            $body = json_encode(
                $this->equipmentPayload(),
                JSON_THROW_ON_ERROR
            );
        }

        return $this->call(
            $method,
            $target,
            [],
            [],
            [],
            $server,
            $body
        );
    }

    /**
     * Reject authenticated equipment management requests
     * that do not include a CSRF token.
     */
    #[DataProvider('operationProvider')]
    public function test_management_rejects_missing_csrf_tokens(
        string $method,
        string $ability
    ): void {
        $this->enableCsrfVerification();

        $this->authenticateUser();

        $equipment = Equipment::factory()->create();

        $snapshot = $this->equipmentSnapshot();

        $response = $this->csrfManagementRequest(
            $method,
            $equipment
        );

        $response->assertStatus(419);

        $response->assertExactJson([
            'error' => 'CSRF token mismatch.',
        ]);

        $this->assertManagementRejected($snapshot);
    }

    /**
     * Reject incorrect plaintext CSRF tokens even when the
     * authenticated account has equipment management permissions.
     */
    #[DataProvider('operationProvider')]
    public function test_management_rejects_invalid_csrf_tokens(
        string $method,
        string $ability
    ): void {
        $this->enableCsrfVerification();

        $this->authenticateUser();

        $equipment = Equipment::factory()->create();

        $snapshot = $this->equipmentSnapshot();

        $this->withSession([
            '_token' => bin2hex(random_bytes(20)),
        ]);

        $response = $this->csrfManagementRequest(
            $method,
            $equipment,
            [
                'HTTP_X_CSRF_TOKEN' => 'invalid-csrf-token',
            ]
        );

        $response->assertStatus(419);

        $response->assertExactJson([
            'error' => 'CSRF token mismatch.',
        ]);

        $this->assertManagementRejected($snapshot);
    }

    /**
     * Reject malformed encrypted Sanctum XSRF headers.
     */
    #[DataProvider('operationProvider')]
    public function test_management_rejects_malformed_xsrf_headers(
        string $method,
        string $ability
    ): void {
        $this->enableCsrfVerification();

        $this->authenticateUser();

        $equipment = Equipment::factory()->create();

        $snapshot = $this->equipmentSnapshot();

        $response = $this->csrfManagementRequest(
            $method,
            $equipment,
            [
                'HTTP_X_XSRF_TOKEN' => 'invalid-encrypted-token',
            ]
        );

        $response->assertStatus(419);

        $response->assertExactJson([
            'error' => 'CSRF token mismatch.',
        ]);

        $this->assertManagementRejected($snapshot);
    }

    /**
     * Verify matching CSRF session tokens permit authorized
     * native Laravel equipment management operations.
     */
    #[DataProvider('operationProvider')]
    public function test_valid_csrf_tokens_allow_equipment_management(
        string $method,
        string $ability
    ): void {
        $this->enableCsrfVerification();

        $this->authenticateUser();

        $equipment = Equipment::factory()->create([
            'name' => 'Original Equipment',
            'asset_tag' => 'ORIGINAL-001',
        ]);

        $token = bin2hex(random_bytes(20));

        $this->withSession([
            '_token' => $token,
        ]);

        $response = $this->csrfManagementRequest(
            $method,
            $equipment,
            [
                'HTTP_X_CSRF_TOKEN' => $token,
            ]
        );

        if ($method === 'POST') {
            $response->assertCreated();

            $this->assertDatabaseCount('equipment', 2);

            $this->assertDatabaseHas('equipment', [
                'id' => $response->json('equipmentId'),
                'asset_tag' => 'CAM-001',
            ]);
        }

        if ($method === 'PUT') {
            $response->assertOk();

            $this->assertDatabaseCount('equipment', 1);

            $this->assertDatabaseHas('equipment', [
                'id' => $equipment->id,
                'name' => 'Digital Camera',
                'asset_tag' => 'CAM-001',
            ]);
        }

        if ($method === 'DELETE') {
            $response->assertOk();

            $this->assertDatabaseCount('equipment', 0);

            $this->assertDatabaseMissing('equipment', [
                'id' => $equipment->id,
            ]);
        }

        $this->assertDatabaseCount('loans', 0);

        Http::assertNothingSent();
    }

    /**
     * Submit a raw equipment management request with controlled
     * content types, query parameters, headers, and request bodies.
     *
     * @param array<string, string> $headers
     */
    private function rawManagementRequest(
        string $method,
        Equipment $equipment,
        string $body = '',
        string $contentType = 'application/json',
        string $query = '',
        array $headers = []
    ): TestResponse {
        $target = $method === 'POST'
            ? '/api/equipment'
            : "/api/equipment/{$equipment->id}";

        return $this->call(
            $method,
            $target.$query,
            [],
            [],
            [],
            [
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => $contentType,
                ...$headers,
            ],
            $body
        );
    }

    /**
     * Reject unexpected query parameters on equipment
     * management endpoints.
     */
    #[DataProvider('operationProvider')]
    public function test_management_rejects_query_parameters(
        string $method,
        string $ability
    ): void {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create();

        $snapshot = $this->equipmentSnapshot();

        $body = $method === 'DELETE'
            ? ''
            : json_encode($this->equipmentPayload(), JSON_THROW_ON_ERROR);

        $response = $this->rawManagementRequest(
            $method,
            $equipment,
            $body,
            'application/json',
            '?status=retired'
        );

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'Unsupported resource request.',
        ]);

        $this->assertManagementRejected($snapshot);
    }

    /**
     * Reject malformed JSON before processing equipment attributes.
     */
    #[DataProvider('operationProvider')]
    public function test_management_rejects_malformed_json(
        string $method,
        string $ability
    ): void {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create();

        $snapshot = $this->equipmentSnapshot();

        $response = $this->rawManagementRequest(
            $method,
            $equipment,
            '{"name":"Camera","asset_tag":'
        );

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'Invalid JSON request.',
        ]);

        $this->assertManagementRejected($snapshot);
    }

    /**
     * Reject nonempty request bodies using unsupported
     * content types.
     */
    #[DataProvider('operationProvider')]
    public function test_management_rejects_unsupported_content_types(
        string $method,
        string $ability
    ): void {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create();

        $snapshot = $this->equipmentSnapshot();

        $response = $this->rawManagementRequest(
            $method,
            $equipment,
            json_encode($this->equipmentPayload(), JSON_THROW_ON_ERROR),
            'text/plain'
        );

        $response->assertStatus(415);

        $response->assertExactJson([
            'error' => 'Unsupported content type.',
        ]);

        $this->assertManagementRejected($snapshot);
    }

    /**
     * Provide HTTP method overrides targeting equipment
     * modification and deletion endpoints.
     *
     * @return array<string, array{string}>
     */
    public static function methodOverrideProvider(): array
    {
        return [
            'Override POST as PUT' => ['PUT'],
            'Override POST as DELETE' => ['DELETE'],
        ];
    }

    /**
     * Reject HTTP method overrides even when the authenticated
     * account has legitimate equipment management permissions.
     */
    #[DataProvider('methodOverrideProvider')]
    public function test_management_rejects_http_method_overrides(
        string $override
    ): void {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create();

        $snapshot = $this->equipmentSnapshot();

        $response = $this->call(
            'POST',
            "/api/equipment/{$equipment->id}",
            [],
            [],
            [],
            [
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_HTTP_METHOD_OVERRIDE' => $override,
            ],
            json_encode($this->equipmentPayload(), JSON_THROW_ON_ERROR)
        );

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'Unsupported resource request.',
        ]);

        $this->assertManagementRejected($snapshot);
    }

    /**
     * Verify borrowers cannot use HTTP method overrides
     * to bypass staff equipment management restrictions.
     */
    #[DataProvider('methodOverrideProvider')]
    public function test_borrowers_cannot_override_management_methods(
        string $override
    ): void {
        $this->authenticateUser(UserRole::Borrower);

        $equipment = Equipment::factory()->create();

        $snapshot = $this->equipmentSnapshot();

        $response = $this->call(
            'POST',
            "/api/equipment/{$equipment->id}",
            [],
            [],
            [],
            [
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_HTTP_METHOD_OVERRIDE' => $override,
            ],
            json_encode($this->equipmentPayload(), JSON_THROW_ON_ERROR)
        );

        $response->assertForbidden();

        $this->assertManagementRejected($snapshot);
    }

    /**
     * Verify equipment creation cannot assign protected database
     * attributes or create associated loan records.
     */
    public function test_creation_ignores_protected_attributes(): void
    {
        $this->authenticateUser();

        $payload = $this->equipmentPayload([
            'id' => 999999,
            'created_at' => '2000-01-01 00:00:00',
            'updated_at' => '2000-01-01 00:00:00',
            'active_equipment_id' => 999999,
            'borrower_id' => 999999,
            'preserve_status' => true,
            'loans' => [
                [
                    'borrower_id' => 999999,
                    'equipment_id' => 999999,
                ],
            ],
        ]);

        $response = $this->createEquipment($payload);

        $response->assertCreated();

        $equipment = Equipment::query()->sole();

        $this->assertNotSame(999999, $equipment->id);

        $this->assertSame(
            $equipment->id,
            $response->json('equipmentId')
        );

        $this->assertNotSame(
            '2000-01-01 00:00:00',
            $equipment->getRawOriginal('created_at')
        );

        $this->assertNotSame(
            '2000-01-01 00:00:00',
            $equipment->getRawOriginal('updated_at')
        );

        $this->assertSame('Digital Camera', $equipment->name);
        $this->assertSame('CAM-001', $equipment->asset_tag);
        $this->assertSame('available', $equipment->status);

        $this->assertDatabaseCount('equipment', 1);
        $this->assertDatabaseCount('loans', 0);

        Http::assertNothingSent();
    }

    /**
     * Verify equipment modification cannot replace primary keys,
     * overwrite protected timestamps, or modify unrelated equipment.
     */
    public function test_update_ignores_protected_attributes(): void
    {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create([
            'name' => 'Original Equipment',
            'asset_tag' => 'ORIGINAL-001',
        ]);

        $unrelated = Equipment::factory()->create([
            'name' => 'Unrelated Equipment',
            'asset_tag' => 'UNRELATED-001',
        ]);

        $equipment->refresh();
        $unrelated->refresh();

        $originalId = $equipment->id;
        $originalCreatedAt = $equipment->getRawOriginal('created_at');
        $unrelatedAttributes = $unrelated->getRawOriginal();

        $payload = $this->equipmentPayload([
            'id' => $unrelated->id,
            'created_at' => '2000-01-01 00:00:00',
            'updated_at' => '2000-01-01 00:00:00',
            'active_equipment_id' => $unrelated->id,
            'borrower_id' => 999999,
            'loans' => [
                [
                    'borrower_id' => 999999,
                    'equipment_id' => $unrelated->id,
                ],
            ],
        ]);

        $response = $this->updateEquipment(
            $equipment->id,
            $payload
        );

        $response->assertOk();

        $equipment->refresh();

        $this->assertSame($originalId, $equipment->id);

        $this->assertSame(
            $originalCreatedAt,
            $equipment->getRawOriginal('created_at')
        );

        $this->assertNotSame(
            '2000-01-01 00:00:00',
            $equipment->getRawOriginal('updated_at')
        );

        $this->assertSame('Digital Camera', $equipment->name);
        $this->assertSame('CAM-001', $equipment->asset_tag);

        $this->assertSame(
            $unrelatedAttributes,
            $unrelated->refresh()->getRawOriginal()
        );

        $this->assertDatabaseCount('equipment', 2);
        $this->assertDatabaseCount('loans', 0);

        Http::assertNothingSent();
    }

    /**
     * Provide equipment identifiers that violate the existing
     * positive integer route constraints.
     *
     * @return array<string, array{string, string}>
     */
    public static function invalidIdentifierProvider(): array
    {
        $identifiers = [
            'Zero' => '0',
            'Negative integer' => '-1',
            'Leading zero' => '01',
            'Alphabetic identifier' => 'invalid',
            'Decimal identifier' => '1.5',
            'Mixed identifier' => '1abc',
        ];

        $cases = [];

        foreach (['PUT', 'DELETE'] as $method) {
            foreach ($identifiers as $description => $identifier) {
                $cases["{$method} / {$description}"] = [
                    $method,
                    $identifier,
                ];
            }
        }

        return $cases;
    }

    /**
     * Verify invalid equipment identifiers are rejected during
     * route matching before equipment management executes.
     */
    #[DataProvider('invalidIdentifierProvider')]
    public function test_invalid_equipment_identifiers_are_rejected(
        string $method,
        string $identifier
    ): void {
        $this->authenticateUser();

        Equipment::factory()->create();

        $snapshot = $this->equipmentSnapshot();

        $response = $this->json(
            $method,
            "/api/equipment/{$identifier}",
            $method === 'PUT' ? $this->equipmentPayload() : []
        );

        $response->assertNotFound();

        $this->assertManagementRejected($snapshot);
    }

    /**
     * Verify valid encrypted XSRF cookies issued by Sanctum
     * support native equipment management requests.
     */
    #[DataProvider('operationProvider')]
    public function test_valid_encrypted_xsrf_headers_allow_management(
        string $method,
        string $ability
    ): void {
        $this->enableCsrfVerification();

        $this->authenticateUser();

        $equipment = Equipment::factory()->create([
            'name' => 'Original Equipment',
            'asset_tag' => 'ORIGINAL-001',
        ]);

        // Retrieve the same CSRF cookie used by the React SPA.
        $csrfResponse = $this->get('/sanctum/csrf-cookie');

        $csrfResponse->assertNoContent();

        $csrfResponse->assertCookie('XSRF-TOKEN');

        // Retrieve the encrypted cookie value without test-side
        // decryption so the middleware processes the actual header.
        $cookie = $csrfResponse->getCookie('XSRF-TOKEN', false);

        $this->assertNotNull($cookie);

        $response = $this->csrfManagementRequest(
            $method,
            $equipment,
            [
                'HTTP_X_XSRF_TOKEN' => $cookie->getValue(),
            ]
        );

        if ($method === 'POST') {
            $response->assertCreated();

            $this->assertDatabaseCount('equipment', 2);

            $this->assertDatabaseHas('equipment', [
                'id' => $response->json('equipmentId'),
                'asset_tag' => 'CAM-001',
            ]);
        }

        if ($method === 'PUT') {
            $response->assertOk();

            $this->assertDatabaseHas('equipment', [
                'id' => $equipment->id,
                'asset_tag' => 'CAM-001',
            ]);
        }

        if ($method === 'DELETE') {
            $response->assertOk();

            $this->assertDatabaseMissing('equipment', [
                'id' => $equipment->id,
            ]);
        }

        $this->assertDatabaseCount('loans', 0);

        Http::assertNothingSent();
    }

    /**
     * Verify migrated equipment management endpoints remain
     * native when transitional Express forwarding is enabled.
     */
    #[DataProvider('operationProvider')]
    public function test_management_never_forwards_to_enabled_bridge(
        string $method,
        string $ability
    ): void {
        config([
            'auth_bridge.enabled' => true,
            'auth_bridge.url' => 'http://app:3000',
            'auth_bridge.secret' => str_repeat('ab', 32),
            'auth_bridge.connect_timeout' => 3,
            'auth_bridge.timeout' => 10,
        ]);

        $this->authenticateUser(UserRole::DepartmentLead);

        $equipment = Equipment::factory()->create([
            'name' => 'Original Equipment',
            'asset_tag' => 'ORIGINAL-001',
        ]);

        $response = $this->managementRequest(
            $method,
            $equipment
        );

        if ($method === 'POST') {
            $response->assertCreated();

            $response->assertExactJson([
                'message' => 'Equipment added successfully',
                'equipmentId' => $response->json('equipmentId'),
            ]);

            $this->assertDatabaseCount('equipment', 2);

            $this->assertDatabaseHas('equipment', [
                'id' => $response->json('equipmentId'),
                'asset_tag' => 'CAM-001',
            ]);
        }

        if ($method === 'PUT') {
            $response->assertOk();

            $response->assertExactJson([
                'message' => 'Equipment updated successfully',
            ]);

            $this->assertDatabaseHas('equipment', [
                'id' => $equipment->id,
                'asset_tag' => 'CAM-001',
            ]);
        }

        if ($method === 'DELETE') {
            $response->assertOk();

            $response->assertExactJson([
                'message' => 'Equipment deleted successfully',
            ]);

            $this->assertDatabaseMissing('equipment', [
                'id' => $equipment->id,
            ]);
        }

        $this->assertDatabaseCount('loans', 0);

        Http::assertNothingSent();
    }
}
