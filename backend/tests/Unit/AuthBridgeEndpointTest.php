<?php

namespace Tests\Unit;

use App\Services\AuthBridgeEndpoint;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AuthBridgeEndpointTest extends TestCase
{
    private AuthBridgeEndpoint $endpoint;

    protected function setUp(): void
    {
        parent::setUp();

        $this->endpoint = new AuthBridgeEndpoint();
    }

    #[DataProvider('approvedEndpointProvider')]
    public function test_approved_endpoints_are_accepted(
        string $method,
        string $target
    ): void {
        $this->assertTrue(
            $this->endpoint->isAllowed($method, $target)
        );

        $this->endpoint->validate($method, $target);
    }

    public static function approvedEndpointProvider(): array
    {
        return [
            'equipment history' => ['GET', '/equipment/42/history'],
        ];
    }

    #[DataProvider('unsupportedEndpointProvider')]
    public function test_unsupported_endpoints_are_rejected(
        string $method,
        string $target
    ): void {
        $this->assertFalse(
            $this->endpoint->isAllowed($method, $target)
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Unsupported authentication bridge endpoint.'
        );

        $this->endpoint->validate($method, $target);
    }

    public static function unsupportedEndpointProvider(): array
    {
        return [
            // Migrated native Laravel resource endpoints.
            'view loans' => ['GET', '/loans'],
            'active loans' => ['GET', '/loans/active'],
            'overdue loans' => ['GET', '/loans/overdue'],
            'borrower loans' => ['GET', '/loans/borrower/42'],
            'borrower history' => ['GET', '/loans/borrower/history/42'],
            'personal loans' => ['GET', '/loans/my'],
            'view users' => ['GET', '/users'],
            'create user' => ['POST', '/users'],
            'update user' => ['PUT', '/users/42'],
            'delete user' => ['DELETE', '/users/42'],
            'native equipment inventory' => ['GET', '/equipment'],
            'native equipment creation' => ['POST', '/equipment'],
            'native equipment modification' => ['PUT', '/equipment/42'],
            'native equipment deletion' => ['DELETE', '/equipment/42'],
            'checkout options' => ['GET', '/loans/checkout-options'],
            'checkout equipment' => ['POST', '/loans/checkout'],
            // Authentication and unrelated endpoints.
            'root' => ['GET', '/'],
            'login' => ['POST', '/login'],
            'logout' => ['POST', '/logout'],
            'session' => ['GET', '/session'],
            'health' => ['GET', '/health'],
            'Laravel login' => ['POST', '/api/login'],
            'Sanctum initialization' => ['GET', '/sanctum/csrf-cookie'],
            'unknown resource' => ['GET', '/unknown'],

            // Unsupported HTTP methods.
            'HEAD' => ['HEAD', '/equipment/42/history'],
            'OPTIONS' => ['OPTIONS', '/equipment/42/history'],
            'TRACE' => ['TRACE', '/equipment/42/history'],
            'CONNECT' => ['CONNECT', '/equipment/42/history'],
            'lowercase method' => ['get', '/equipment/42/history'],
            'mixed capitalization' => ['Get', '/equipment/42/history'],
            'empty method' => ['', '/equipment/42/history'],
            'method whitespace' => [' GET ', '/equipment/42/history'],

            // Incorrect method and endpoint combinations.
            'delete equipment collection' => ['DELETE', '/equipment'],
            'delete user collection' => ['DELETE', '/users'],
            'delete history' => ['DELETE', '/equipment/42/history'],
            'create personal loans' => ['POST', '/loans/my'],
            'update history' => ['PUT', '/equipment/42/history'],
            'read checkout submission' => ['GET', '/loans/checkout'],
            'return equipment' => ['PATCH', '/loans/42/return'],
            'read return submission' => ['GET', '/loans/42/return'],
            'patch user' => ['PATCH', '/users/42'],
            'patch equipment' => ['PATCH', '/equipment/42'],

            // Invalid resource identifiers.
            'zero equipment ID' => ['PUT', '/equipment/0'],
            'negative equipment ID' => ['DELETE', '/equipment/-1'],
            'decimal equipment ID' => ['PUT', '/equipment/1.5'],
            'alphabetic equipment ID' => ['GET', '/equipment/abc/history'],
            'zero user ID' => ['DELETE', '/users/0'],
            'negative user ID' => ['PUT', '/users/-5'],
            'leading zero user ID' => ['PUT', '/users/042'],
            'missing user ID' => ['DELETE', '/users/'],
            'zero loan ID' => ['PATCH', '/loans/0/return'],
            'invalid borrower ID' => ['GET', '/loans/borrower/abc'],
            'missing borrower ID' => ['GET', '/loans/borrower/'],
            'invalid history ID' => ['GET', '/loans/borrower/history/-1'],

            // Unsupported destination formats.
            'empty target' => ['GET', ''],
            'missing leading slash' => ['GET', 'equipment'],
            'external URL' => ['GET', 'https://example.com/equipment'],
            'absolute internal URL' => ['GET', 'http://app:3000/users'],
            'protocol relative URL' => ['GET', '//example.com/users'],
            'trailing slash' => ['GET', '/equipment/'],
            'unexpected query' => ['GET', '/equipment?page=2'],
            'unexpected fragment' => ['GET', '/users#details'],
            'unexpected nested path' => ['GET', '/equipment/42/details'],
            'duplicate slash' => ['GET', '/loans//active'],
            'uppercase path' => ['GET', '/EQUIPMENT'],
            'leading whitespace' => ['GET', ' /equipment'],
            'trailing whitespace' => ['GET', '/equipment '],
            'newline' => ['GET', "/equipment\n"],
            'carriage return' => ['GET', "/equipment\r"],
            'null byte' => ['GET', "/equipment\0"],
            'backslash' => ['GET', '/equipment\\history'],
            'unexpected API prefix' => ['GET', '/api/equipment'],
        ];
    }
}
