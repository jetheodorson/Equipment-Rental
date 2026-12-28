<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

final class UserManagementSecurityTest extends UserManagementTestCase
{
    public static function methods(): array
    {
        return [['GET'], ['POST'], ['PUT'], ['DELETE']];
    }

    #[DataProvider('methods')]
    public function test_guests_and_borrowers_are_denied_before_validation(string $method): void
    {
        $target = User::factory()->create();
        $path = in_array($method, ['GET', 'POST'], true) ? '/api/users' : "/api/users/{$target->id}";
        $this->resource($method, $path)->assertUnauthorized();
        $this->actingAs($target, 'web');
        $this->resource($method, $path)->assertForbidden();
        $this->assertDatabaseCount('users', 1);
        Http::assertNothingSent();
    }

    public static function writes(): array
    {
        return [['POST'], ['PUT'], ['DELETE']];
    }

    #[DataProvider('writes')]
    public function test_real_csrf_check_on_each_native_write(string $method): void
    {
        $this->app->bind(PreventRequestForgery::class, static function ($app) {
            return new class($app, $app->make('encrypter')) extends PreventRequestForgery {
                protected function runningUnitTests(): bool
                {
                    return false;
                }
            };
        });

        $this->staff();
        $target = User::factory()->create();
        $path = $method === 'POST' ? '/api/users' : "/api/users/{$target->id}";
        $data = match ($method) {
            'POST' => $this->creation(),
            'PUT' => $this->profile($target, ['is_active' => false]),
            'DELETE' => [],
        };
        foreach ([[], ['X-CSRF-TOKEN' => 'bad'], ['X-XSRF-TOKEN' => 'bad']] as $headers) {
            $this->json($method, $path, $data, $headers)->assertStatus(419)
                ->assertExactJson(['error' => 'CSRF token mismatch.']);
        }
        $this->assertDatabaseCount('users', 2);
        $this->assertTrue($target->fresh()->is_active);
        $token = bin2hex(random_bytes(20));
        $this->withSession(['_token' => $token])
            ->json($method, $path, $data, ['X-CSRF-TOKEN' => $token])
            ->assertStatus($method === 'POST' ? 201 : 200);
        Http::assertNothingSent();
    }

    public function test_rejects_unsupported_requests_before_mutations(): void
    {
        $actor = $this->staff();
        $this->resource('GET', '/api/users?role=borrower')->assertStatus(400)
            ->assertExactJson(['error' => 'Unsupported resource request.']);
        $this->resource('GET', '/api/users', '[]')->assertStatus(400)
            ->assertExactJson(['error' => 'Unexpected request body.']);
        $this->resource('POST', '/api/users', '{"password":')->assertStatus(400)
            ->assertExactJson(['error' => 'Invalid JSON request.']);
        $this->resource('PUT', '/api/users/1', '{}', 'text/plain')->assertStatus(415)
            ->assertExactJson(['error' => 'Unsupported content type.']);
        $this->resource('DELETE', '/api/users/1?force=true')->assertStatus(400);
        $this->withHeader('X-HTTP-Method-Override', 'DELETE')->postJson("/api/users/{$actor->id}")
            ->assertStatus(400)->assertExactJson(['error' => 'Unsupported resource request.']);
        $this->assertDatabaseCount('users', 1);
        Http::assertNothingSent();
    }

    public function test_staff_must_control_both_current_and_requested_roles(): void
    {
        $actor = $this->staff();
        $target = User::factory()->create();
        $denial = ['error' => 'Only department leads can manage staff accounts'];
        $this->deleteJson("/api/users/{$actor->id}")->assertForbidden()
            ->assertExactJson(['error' => 'You cannot delete your own account']);
        foreach (['lab_staff', 'department_lead'] as $role) {
            $other = User::factory()->create(['role' => $role]);
            $this->postJson('/api/users', ['role' => $role] + $this->creation())
                ->assertForbidden()->assertExactJson($denial);
            $this->putJson("/api/users/{$target->id}", $this->profile($target, [
                'actor_id' => $other->id, 'role' => $role,
            ]))->assertForbidden()->assertExactJson($denial);
            $this->putJson("/api/users/{$other->id}", $this->profile($other, ['role' => 'borrower']))
                ->assertForbidden()->assertExactJson($denial);
            $this->deleteJson("/api/users/{$other->id}")->assertForbidden()->assertExactJson($denial);
            $this->assertSame($role, $other->fresh()->role);
        }
        $this->assertSame('borrower', $target->fresh()->role);
        $this->assertDatabaseCount('users', 4);
    }

    public function test_lead_can_assign_roles_but_cannot_delete_self(): void
    {
        $lead = $this->staff('department_lead');
        $this->deleteJson("/api/users/{$lead->id}")->assertForbidden()
            ->assertExactJson(['error' => 'You cannot delete your own account']);
        $id = $this->postJson('/api/users', ['role' => 'lab_staff'] + $this->creation())
            ->assertCreated()->json('userId');
        $target = User::findOrFail($id);
        foreach (['department_lead', 'borrower', 'lab_staff'] as $role) {
            $this->putJson("/api/users/{$id}", $this->profile($target, ['role' => $role]))->assertOk();
            $this->assertSame($role, $target->fresh()->role);
        }
        $this->deleteJson("/api/users/{$id}")->assertOk();
    }

    public static function revocations(): array
    {
        return [['disable'], ['delete']];
    }

    #[DataProvider('revocations')]
    public function test_native_write_revokes_session_at_next_check_and_cookie_cannot_be_replayed(
        string $action
    ): void {
        $lead = $this->staff('department_lead');
        $target = User::factory()->create(['role' => 'lab_staff']);
        $key = Auth::guard('web')->getName();

        // Save the second browser's session independently of the acting lead.
        $store = app('session.store');
        $this->withSession([$key => $target->id, 'marker' => true]);
        $oldId = $store->getId();
        $store->save();
        $store->flush();
        $store->setId(bin2hex(random_bytes(20)));
        $this->assertNotEmpty($store->getHandler()->read($oldId));

        $path = "/api/users/{$target->id}";
        if ($action === 'delete') {
            $this->deleteJson($path)->assertOk();
        } else {
            $this->putJson($path, $this->profile($target, ['is_active' => false]))->assertOk();
        }

        Auth::forgetGuards();
        $store->flush();
        $this->withCredentials()->withCookie(config('session.cookie'), $oldId);
        $this->getJson('/api/users')->assertUnauthorized()->assertSessionMissing($key)
            ->assertSessionMissing('marker');
        $this->assertEmpty($store->getHandler()->read($oldId));

        if ($action === 'disable') {
            $this->postJson('/api/login', ['email' => $target->email, 'password' => 'password'])
                ->assertUnauthorized();
            $this->actingAs($lead, 'web');
            $this->putJson($path, $this->profile($target, ['is_active' => true]))->assertOk();
            $this->assertTrue($target->fresh()->is_active);
        }

        Auth::forgetGuards();
        $store->flush();
        $this->withCredentials()->withCookie(config('session.cookie'), $oldId);
        $this->getJson('/api/session')->assertExactJson(['loggedIn' => false, 'user' => null]);
        $this->getJson('/api/users')->assertUnauthorized();
    }

    public function test_self_deactivation_invalidates_current_session(): void
    {
        $actor = $this->staff('department_lead');
        $this->putJson("/api/users/{$actor->id}", $this->profile($actor, ['is_active' => false]))
            ->assertOk()->assertSessionMissing(Auth::guard('web')->getName());
        $this->assertGuest('web');
        $this->assertFalse($actor->fresh()->is_active);
    }
}
