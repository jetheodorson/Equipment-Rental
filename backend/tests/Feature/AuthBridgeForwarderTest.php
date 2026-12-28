<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AuthBridgeForwarder;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthBridgeForwarderTest extends TestCase
{
    private AuthBridgeForwarder $forwarder;

    private const BASE_URL = 'http://app:3000';

    protected function setUp(): void
    {
        parent::setUp();

        // Prevent unintended external HTTP communication.
        Http::preventStrayRequests();

        config([
            'auth_bridge.enabled' => true,
            'auth_bridge.url' => self::BASE_URL,
            'auth_bridge.secret' => str_repeat('ab', 32),
            'auth_bridge.connect_timeout' => 3,
            'auth_bridge.timeout' => 10,
        ]);

        $this->forwarder = app(AuthBridgeForwarder::class);
    }

    /**
     * Establish an authenticated Laravel user without database writes.
     */
    private function authenticateUser(string $role = 'borrower'): User
    {
        $user = new User();

        $user->forceFill([
            'id' => 42,
            'name' => 'Bridge Forwarding Test',
            'email' => 'forwarding@example.com',
            'role' => $role,
            'is_active' => true,
        ]);

        $this->actingAs($user, 'web');

        return $user;
    }

    /**
     * Construct a request with Laravel session support.
     */
    private function createRequest(
        string $method = 'GET',
        string $target = '/loans/my',
        string $body = ''
    ): Request {
        $request = Request::create(
            '/api'.$target,
            $method,
            [],
            [],
            [],
            [
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/json',
            ],
            $body
        );

        $request->setLaravelSession(app('session.store'));

        return $request;
    }

    public function test_authenticated_request_is_forwarded(): void
    {
        $this->authenticateUser();

        Http::fake([
            self::BASE_URL.'/loans/my' => Http::response([
                ['id' => 1, 'equipment_name' => 'Camera'],
            ], 200),
        ]);

        $response = $this->forwarder->forward(
            $this->createRequest(),
            '/loans/my'
        );

        $this->assertSame(200, $response->getStatusCode());

        $this->assertSame(
            [['id' => 1, 'equipment_name' => 'Camera']],
            json_decode($response->getContent(), true)
        );

        Http::assertSentCount(1);
    }

    public function test_forwarded_request_contains_signed_headers(): void
    {
        $this->authenticateUser();

        Http::fake([
            '*' => Http::response([], 200),
        ]);

        $this->forwarder->forward(
            $this->createRequest(),
            '/loans/my'
        );

        Http::assertSent(function (ClientRequest $request): bool {
            return $request->url() === self::BASE_URL.'/loans/my'
                && $request->method() === 'GET'
                && $request->hasHeader('X-Bridge-Version', 'v1')
                && $request->hasHeader('X-Bridge-User-Id', '42')
                && $request->hasHeader('X-Bridge-Timestamp')
                && $request->hasHeader('X-Bridge-Nonce')
                && $request->hasHeader('X-Bridge-Signature');
        });
    }

    public function test_browser_credentials_are_not_forwarded(): void
    {
        $this->authenticateUser();

        Http::fake([
            '*' => Http::response([], 200),
        ]);

        $request = $this->createRequest();

        $request->headers->set('Authorization', 'Bearer test-token');
        $request->headers->set('Cookie', 'equipment.sid=test-session');
        $request->headers->set('X-XSRF-TOKEN', 'browser-token');
        $request->headers->set('X-Bridge-Role', 'department_lead');

        $this->forwarder->forward($request, '/loans/my');

        Http::assertSent(function (ClientRequest $request): bool {
            return ! $request->hasHeader('Authorization')
                && ! $request->hasHeader('Cookie')
                && ! $request->hasHeader('X-XSRF-TOKEN')
                && ! $request->hasHeader('X-Bridge-Role')
                && ! $request->hasHeader('X-Bridge-Secret');
        });
    }

    public function test_authenticated_identity_overrides_client_headers(): void
    {
        $this->authenticateUser();

        Http::fake([
            '*' => Http::response([], 200),
        ]);

        $request = $this->createRequest();

        $request->headers->set('X-Bridge-User-Id', '999');
        $request->headers->set('X-Bridge-Signature', 'untrusted');

        $this->forwarder->forward($request, '/loans/my');

        Http::assertSent(function (ClientRequest $request): bool {
            return $request->hasHeader('X-Bridge-User-Id', '42')
                && ! $request->hasHeader(
                    'X-Bridge-Signature',
                    'untrusted'
                );
        });
    }

    public function test_exact_json_request_bytes_are_preserved(): void
    {
        $this->authenticateUser('lab_staff');

        Http::fake([
            '*' => Http::response(['id' => 1], 201),
        ]);

        $body = '{"condition": "good", "notes": "Test"}';

        $response = $this->forwarder->forward(
            $this->createRequest('PATCH', '/loans/7/return', $body),
            '/loans/7/return'
        );

        $this->assertSame(201, $response->getStatusCode());

        Http::assertSent(function (ClientRequest $request) use ($body): bool {
            return $request->method() === 'PATCH'
                && $request->body() === $body
                && $request->hasHeader('Content-Type', 'application/json');
        });
    }

    public function test_forwarded_signature_matches_transmitted_bytes(): void
    {
        $this->authenticateUser('department_lead');

        Http::fake([
            '*' => Http::response([], 200),
        ]);

        $body = '{"return_condition_notes":"José García"}';

        $this->forwarder->forward(
            $this->createRequest('PATCH', '/loans/7/return', $body),
            '/loans/7/return'
        );

        Http::assertSent(function (ClientRequest $request): bool {
            $payload = implode("\n", [
                'equipment-rental-bridge-v1',
                $request->method(),
                '/loans/7/return',
                $request->header('X-Bridge-User-Id')[0],
                $request->header('X-Bridge-Timestamp')[0],
                $request->header('X-Bridge-Nonce')[0],
                hash('sha256', $request->body()),
            ]);

            $expected = hash_hmac(
                'sha256',
                $payload,
                hex2bin(config('auth_bridge.secret'))
            );

            return $request->hasHeader(
                'X-Bridge-Signature',
                $expected
            );
        });
    }

    public function test_disabled_bridge_prevents_forwarding(): void
    {
        $this->authenticateUser();

        config(['auth_bridge.enabled' => false]);

        Http::fake();

        $response = $this->forwarder->forward(
            $this->createRequest(),
            '/loans/my'
        );

        $this->assertSame(503, $response->getStatusCode());

        Http::assertNothingSent();
    }

    public function test_missing_session_prevents_forwarding(): void
    {
        Http::fake();

        $request = Request::create('/api/loans/my', 'GET');

        $response = $this->forwarder->forward($request, '/loans/my');

        $this->assertSame(401, $response->getStatusCode());

        Http::assertNothingSent();
    }

    public function test_guest_session_prevents_forwarding(): void
    {
        Http::fake();

        $response = $this->forwarder->forward(
            $this->createRequest(),
            '/loans/my'
        );

        $this->assertSame(401, $response->getStatusCode());

        Http::assertNothingSent();
    }

    public function test_unrecognized_roles_prevent_forwarding(): void
    {
        $this->authenticateUser('admin');

        Http::fake();

        $response = $this->forwarder->forward(
            $this->createRequest(),
            '/loans/my'
        );

        $this->assertSame(403, $response->getStatusCode());

        Http::assertNothingSent();
    }

    #[DataProvider('rejectedTargetProvider')]
    public function test_unsupported_targets_prevent_forwarding(
        string $target
    ): void {
        $this->authenticateUser();

        Http::fake();

        $response = $this->forwarder->forward(
            $this->createRequest(),
            $target
        );

        $this->assertSame(400, $response->getStatusCode());

        Http::assertNothingSent();
    }

    public static function rejectedTargetProvider(): array
    {
        return [
            'migrated equipment inventory' => ['/equipment'],
            'root' => ['/'],
            'login' => ['/login'],
            'logout' => ['/logout'],
            'session' => ['/session'],
            'health' => ['/health'],
            'unknown resource' => ['/unknown'],
            'external destination' => ['https://example.com/equipment'],
            'unexpected query' => ['/loans/my?page=2'],
            'invalid identifier' => ['/equipment/invalid/history'],
        ];
    }

    /**
     * Provide management endpoints that have migrated
     * to native Laravel controllers.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function migratedResourceProvider(): array
    {
        return [
            'Native checkout options' => ['GET', '/loans/checkout-options', ''],
            'Native checkout' => ['POST', '/loans/checkout', '{}'],
            'Native user listing' => ['GET', '/users', ''],
            'Native user creation' => ['POST', '/users', '{}'],
            'Native user modification' => ['PUT', '/users/42', '{}'],
            'Native user deletion' => ['DELETE', '/users/42', ''],
            'Native equipment creation' => [
                'POST',
                '/equipment',
                '{"name":"Camera","asset_tag":"CAM-001"}',
            ],
            'Native equipment modification' => [
                'PUT',
                '/equipment/42',
                '{"name":"Updated Camera"}',
            ],
            'Native equipment deletion' => [
                'DELETE',
                '/equipment/42',
                '',
            ],
        ];
    }

    /**
     * Verify migrated management destinations cannot
     * be forwarded directly through the authentication bridge.
     */
    #[DataProvider('migratedResourceProvider')]
    public function test_migrated_resources_cannot_be_forwarded(
        string $method,
        string $target,
        string $body
    ): void {
        $this->authenticateUser('department_lead');

        Http::fake();

        $response = $this->forwarder->forward(
            $this->createRequest($method, $target, $body),
            $target
        );

        $this->assertSame(400, $response->getStatusCode());

        $this->assertSame(
            ['error' => 'Unsupported resource request.'],
            json_decode($response->getContent(), true)
        );

        Http::assertNothingSent();
    }

    public function test_incoming_query_parameters_are_rejected(): void
    {
        $this->authenticateUser();

        Http::fake();

        $request = $this->createRequest();

        $request->query->set('page', '2');

        $response = $this->forwarder->forward($request, '/loans/my');

        $this->assertSame(400, $response->getStatusCode());

        Http::assertNothingSent();
    }

    public function test_get_requests_with_bodies_are_rejected(): void
    {
        $this->authenticateUser();

        Http::fake();

        $response = $this->forwarder->forward(
            $this->createRequest('GET', '/loans/my', '{}'),
            '/loans/my'
        );

        $this->assertSame(400, $response->getStatusCode());

        Http::assertNothingSent();
    }

    public function test_malformed_json_is_rejected(): void
    {
        $this->authenticateUser('lab_staff');

        Http::fake();

        $response = $this->forwarder->forward(
            $this->createRequest('PATCH', '/loans/7/return', '{"condition":'),
            '/loans/7/return'
        );

        $this->assertSame(400, $response->getStatusCode());

        $this->assertSame(
            ['error' => 'Invalid JSON request.'],
            json_decode($response->getContent(), true)
        );

        Http::assertNothingSent();
    }

    public function test_non_json_payloads_are_rejected(): void
    {
        $this->authenticateUser('lab_staff');

        Http::fake();

        $request = $this->createRequest(
            'PATCH',
            '/loans/7/return',
            'condition=good'
        );

        $request->headers->set(
            'Content-Type',
            'application/x-www-form-urlencoded'
        );

        $response = $this->forwarder->forward($request, '/loans/7/return');

        $this->assertSame(415, $response->getStatusCode());

        $this->assertSame(
            ['error' => 'Unsupported content type.'],
            json_decode($response->getContent(), true)
        );

        Http::assertNothingSent();
    }

    public function test_invalid_bridge_secret_prevents_forwarding(): void
    {
        $this->authenticateUser();

        config(['auth_bridge.secret' => 'invalid']);

        Http::fake();

        $response = $this->forwarder->forward(
            $this->createRequest(),
            '/loans/my'
        );

        $this->assertSame(503, $response->getStatusCode());

        Http::assertNothingSent();
    }

    public function test_invalid_bridge_destination_prevents_forwarding(): void
    {
        $this->authenticateUser();

        config(['auth_bridge.url' => 'https://example.com']);

        Http::fake();

        $response = $this->forwarder->forward(
            $this->createRequest(),
            '/loans/my'
        );

        $this->assertSame(503, $response->getStatusCode());

        Http::assertNothingSent();
    }

        #[DataProvider('preservedStatusProvider')]
    public function test_express_response_status_and_data_are_preserved(
        int $status
    ): void {
        $this->authenticateUser('lab_staff');

        $payload = [
            'message' => 'Resource response',
        ];

        Http::fake([
            '*' => Http::response($payload, $status),
        ]);

        $response = $this->forwarder->forward(
            $this->createRequest('GET', '/loans'),
            '/loans'
        );

        $this->assertSame($status, $response->getStatusCode());

        $this->assertSame(
            $payload,
            json_decode($response->getContent(), true)
        );

        Http::assertSentCount(1);
    }

    public static function preservedStatusProvider(): array
    {
        return [
            'successful request' => [200],
            'created resource' => [201],
            'bad request' => [400],
            'authentication required' => [401],
            'forbidden' => [403],
            'missing resource' => [404],
            'resource conflict' => [409],
            'validation failure' => [422],
            'rate limiting' => [429],
        ];
    }

    public function test_no_content_response_is_preserved(): void
    {
        $this->authenticateUser('department_lead');

        Http::fake([
            '*' => Http::response('', 204),
        ]);

        $response = $this->forwarder->forward(
            $this->createRequest('PATCH', '/loans/42/return'),
            '/loans/42/return'
        );

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame('', $response->getContent());

        Http::assertSentCount(1);
    }

    #[DataProvider('redirectStatusProvider')]
    public function test_internal_redirects_are_rejected(int $status): void
    {
        $this->authenticateUser();

        Http::fake([
            '*' => Http::response('', $status, [
                'Location' => 'https://example.com',
            ]),
        ]);

        $response = $this->forwarder->forward(
            $this->createRequest(),
            '/loans/my'
        );

        $this->assertSame(502, $response->getStatusCode());

        $this->assertFalse(
            $response->headers->has('Location')
        );

        Http::assertSentCount(1);
    }

    public static function redirectStatusProvider(): array
    {
        return [
            'permanent redirect' => [301],
            'temporary redirect' => [302],
            'see other' => [303],
            'temporary method-preserving redirect' => [307],
            'permanent method-preserving redirect' => [308],
        ];
    }

    #[DataProvider('serverErrorProvider')]
    public function test_internal_server_errors_are_sanitized(
        int $status
    ): void {
        $this->authenticateUser();

        Http::fake([
            '*' => Http::response([
                'error' => 'Sensitive internal database diagnostics',
            ], $status),
        ]);

        $response = $this->forwarder->forward(
            $this->createRequest(),
            '/loans/my'
        );

        $this->assertSame(502, $response->getStatusCode());

        $this->assertSame(
            ['error' => 'Resource service unavailable.'],
            json_decode($response->getContent(), true)
        );

        $this->assertStringNotContainsString(
            'Sensitive internal database diagnostics',
            $response->getContent()
        );

        Http::assertSentCount(1);
    }

    public static function serverErrorProvider(): array
    {
        return [
            'internal server error' => [500],
            'bad gateway' => [502],
            'service unavailable' => [503],
            'gateway timeout' => [504],
        ];
    }

    public function test_connection_failure_returns_service_unavailable(): void
    {
        $this->authenticateUser();

        Http::fake([
            '*' => Http::failedConnection(),
        ]);

        $response = $this->forwarder->forward(
            $this->createRequest(),
            '/loans/my'
        );

        $this->assertSame(503, $response->getStatusCode());

        $this->assertSame(
            ['error' => 'Resource service unavailable.'],
            json_decode($response->getContent(), true)
        );
    }

    public function test_invalid_json_response_is_rejected(): void
    {
        $this->authenticateUser();

        Http::fake([
            '*' => Http::response('{"invalid":', 200),
        ]);

        $response = $this->forwarder->forward(
            $this->createRequest(),
            '/loans/my'
        );

        $this->assertSame(502, $response->getStatusCode());

        $this->assertSame(
            ['error' => 'Invalid resource service response.'],
            json_decode($response->getContent(), true)
        );
    }

    public function test_html_error_pages_are_not_forwarded(): void
    {
        $this->authenticateUser();

        Http::fake([
            '*' => Http::response(
                '<html>Internal application details</html>',
                200,
                ['Content-Type' => 'text/html']
            ),
        ]);

        $response = $this->forwarder->forward(
            $this->createRequest(),
            '/loans/my'
        );

        $this->assertSame(502, $response->getStatusCode());

        $this->assertStringNotContainsString(
            'Internal application details',
            $response->getContent()
        );
    }

    public function test_express_response_cookies_are_not_forwarded(): void
    {
        $this->authenticateUser();

        Http::fake([
            '*' => Http::response([], 200, [
                'Set-Cookie' => 'equipment.sid=untrusted; HttpOnly',
                'X-Internal-Service' => 'express',
            ]),
        ]);

        $response = $this->forwarder->forward(
            $this->createRequest(),
            '/loans/my'
        );

        $this->assertSame(200, $response->getStatusCode());

        $this->assertFalse(
            $response->headers->has('Set-Cookie')
        );

        $this->assertFalse(
            $response->headers->has('X-Internal-Service')
        );
    }

    public function test_state_changing_requests_are_not_retried(): void
    {
        $this->authenticateUser('lab_staff');

        Http::fake([
            '*' => Http::response([
                'error' => 'Temporary failure',
            ], 503),
        ]);

        $response = $this->forwarder->forward(
            $this->createRequest(
                'PATCH',
                '/loans/7/return',
                '{"condition":"good"}'
            ),
            '/loans/7/return'
        );

        $this->assertSame(502, $response->getStatusCode());

        Http::assertSentCount(1);
    }

    public function test_configured_request_timeouts_are_applied(): void
    {
        $this->authenticateUser();

        $capturedOptions = [];

        Http::globalMiddleware(
            function (callable $handler) use (&$capturedOptions) {
                return function ($request, array $options) use (
                    $handler,
                    &$capturedOptions
                ) {
                    $capturedOptions = $options;

                    return $handler($request, $options);
                };
            }
        );

        Http::fake([
            '*' => Http::response([], 200),
        ]);

        $response = $this->forwarder->forward(
            $this->createRequest(),
            '/loans/my'
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertEquals(3, $capturedOptions['connect_timeout']);
        $this->assertEquals(10, $capturedOptions['timeout']);
    }
}
