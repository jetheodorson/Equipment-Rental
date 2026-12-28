<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

abstract class UserManagementTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->resetIsolatedTestDatabase();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        config(['auth_bridge.enabled' => false]);
        Http::preventStrayRequests();
        Http::fake();
    }

    protected function staff(string $role = 'lab_staff'): User
    {
        $actor = User::factory()->create(['role' => $role]);
        $this->actingAs($actor, 'web');

        return $actor;
    }

    protected function creation(): array
    {
        return [
            'name' => 'Rental User',
            'email' => 'rental-user@example.com',
            'role' => 'borrower',
            'password' => ' A sample password! ',
        ];
    }

    protected function profile(User $target, array $changes = []): array
    {
        return array_replace($target->only(['name', 'email', 'role', 'is_active']), $changes);
    }

    // Laravel's JSON convenience methods can encode an empty array as [].
    // Browser GET and DELETE requests have zero body bytes.
    protected function resource(string $method = 'GET', string $path = '/api/users',
        string $body = '', string $type = 'application/json'): TestResponse
    {
        return $this->call($method, $path, [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => $type,
        ], $body);
    }
}
