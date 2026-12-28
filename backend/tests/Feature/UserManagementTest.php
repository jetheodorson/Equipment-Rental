<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

final class UserManagementTest extends UserManagementTestCase
{
    public static function modes(): array
    {
        return [
            ['lab_staff', false], ['department_lead', false],
            ['lab_staff', true], ['department_lead', true],
        ];
    }

    #[DataProvider('modes')]
    public function test_native_lifecycle_and_public_projection(string $role, bool $enabled): void
    {
        config(['auth_bridge.enabled' => $enabled]);
        $actor = $this->staff($role);
        $data = $this->creation();
        $response = $this->postJson('/api/users', array_replace($data, [
            'name' => '  Rental User  ', 'email' => ' rental-user@example.com ',
            'id' => 500, 'is_active' => false, 'password_hash' => 'forged',
            'created_at' => '1990-01-01', 'remember_token' => 'fake',
        ]))->assertCreated();
        $id = $response->json('userId');
        $this->assertIsInt($id);
        $this->assertNotSame(500, $id);
        $response->assertExactJson(['message' => 'User created successfully', 'userId' => $id]);
        $target = User::findOrFail($id);
        $this->assertTrue($target->is_active);
        $this->assertTrue(Hash::check($data['password'], $target->password_hash));
        $this->assertFalse(Hash::check(trim($data['password']), $target->password_hash));
        $this->assertNotSame('1990-01-01', $target->created_at->toDateString());

        $edit = $this->profile($target, [
            'name' => '  Revised  ', 'is_active' => 0, 'password' => 'changed',
            'password_hash' => 'forged', 'id' => $actor->id, 'updated_at' => '1990-01-01',
        ]);
        $this->putJson("/api/users/{$id}", $edit)->assertOk()
            ->assertExactJson(['message' => 'User updated successfully']);
        $this->assertSame($target->password_hash, $target->fresh()->password_hash);

        $list = $this->resource()->assertOk()->assertExactJson([
            [
                'id' => $id, 'name' => 'Revised', 'email' => $data['email'],
                'role' => 'borrower', 'is_active' => 0,
                'created_at' => $target->getRawOriginal('created_at'),
            ],
            [
                'id' => $actor->id, 'name' => $actor->name, 'email' => $actor->email,
                'role' => $role, 'is_active' => 1,
                'created_at' => $actor->fresh()->getRawOriginal('created_at'),
            ],
        ]);
        $this->assertSame(0, $list->json('0.is_active'));
        $this->assertStringContainsString('no-store', $list->headers->get('Cache-Control'));

        $this->putJson("/api/users/{$id}", $this->profile($target))->assertOk();
        $this->assertTrue($target->fresh()->is_active);
        $this->resource('DELETE', "/api/users/{$id}")->assertOk()
            ->assertExactJson(['message' => 'User deleted successfully']);
        $this->assertDatabaseMissing('users', ['id' => $id]);
        Http::assertNothingSent();
    }

    public function test_a_hash_shaped_password_is_literal_input_and_works_at_login(): void
    {
        $this->staff();
        $data = $this->creation();
        $data['password'] = Hash::make('different password');
        $response = $this->postJson('/api/users', $data)->assertCreated();
        $account = User::findOrFail($response->json('userId'));
        $this->assertNotSame($data['password'], $account->password_hash);
        $this->assertTrue(Hash::check($data['password'], $account->password_hash));
        $this->assertFalse(Hash::check('different password', $account->password_hash));

        Auth::forgetGuards();
        $this->postJson('/api/login', [
            'email' => $data['email'], 'password' => $data['password'],
        ])->assertOk()->assertExactJson([
            'message' => 'Login successful',
            'user' => $account->only(['id', 'name', 'email', 'role']),
        ]);
    }

    public function test_edit_does_not_replace_legacy_credentials(): void
    {
        $this->staff();
        $target = User::factory()->create();
        $legacy = '$2b$12$4i4JcXkgShbykDF0Uydax.7JzuGNjnV/aNzO0D2s1jOwqjvXhVy46';
        DB::table('users')->where('id', $target->id)->update(['password_hash' => $legacy]);

        $this->putJson("/api/users/{$target->id}", $this->profile($target, [
            'name' => 'Legacy', 'password' => 'ignored', 'password_hash' => 'ignored',
        ]))->assertOk();
        $this->assertSame($legacy, $target->fresh()->password_hash);
        config(['hashing.bcrypt.rounds' => 12]);
        Hash::forgetDrivers();
        Auth::forgetGuards();
        $this->postJson('/api/login', [
            'email' => $target->email, 'password' => 'CompatibilityTest123!',
        ])->assertOk()->assertJsonPath('user.id', $target->id);
        $this->assertSame($legacy, $target->fresh()->password_hash);
    }

    public static function invalidData(): iterable
    {
        foreach (['POST', 'PUT'] as $method) {
            foreach ([
                ['name', '   '], ['name', []], ['name', str_repeat('😀', 51)],
                ['email', 'bad'], ['email', 'a@localhost'], ['email', 1],
                ['email', str_repeat('a', 245).'@example.org'],
                ['role', 'admin'], ['role', ' borrower '], ['role', ['borrower']],
                ['role', 'LAB_STAFF'], ['role', false],
            ] as [$field, $value]) {
                yield [$method, $field, $value];
            }
        }
        foreach ([null, ' ', false, [], 42, "a\0b", str_repeat('é', 37)] as $value) {
            yield ['POST', 'password', $value];
        }
        foreach ([null, '', '0', '1', 'true', 2, -1, [], ' 1 '] as $value) {
            yield ['PUT', 'is_active', $value];
        }
    }

    #[DataProvider('invalidData')]
    public function test_rejected_fields_leave_rows_intact(string $method, string $key, mixed $value): void
    {
        $this->staff('department_lead');
        $target = User::factory()->create();
        $before = DB::table('users')->orderBy('id')->get()->all();
        $creating = $method === 'POST';
        $data = $creating ? $this->creation() : $this->profile($target);
        $data[$key] = $value;
        $url = $creating ? '/api/users' : "/api/users/{$target->id}";
        $missing = $value === null || $value === false || (is_string($value) && trim($value) === '');
        $this->json($method, $url, $data)->assertStatus(400)->assertExactJson([
            'error' => $creating && $missing ? 'All fields are required' : 'Invalid user data',
        ]);
        $this->assertEquals($before, DB::table('users')->orderBy('id')->get()->all());
    }

    public function test_required_fields_boundaries_and_exact_status_types(): void
    {
        $this->staff();
        $data = $this->creation();
        $data['name'] = str_repeat('é', 100);
        $data['password'] = str_repeat('é', 36);
        foreach (array_keys($data) as $key) {
            $this->postJson('/api/users', array_diff_key($data, [$key => true]))
                ->assertStatus(400)->assertExactJson(['error' => 'All fields are required']);
        }
        $id = $this->postJson('/api/users', $data)->assertCreated()->json('userId');
        $target = User::findOrFail($id);
        $this->assertSame($data['name'], $target->name);
        $profile = $this->profile($target);
        foreach (array_keys($profile) as $key) {
            $this->putJson("/api/users/{$id}", array_diff_key($profile, [$key => true]))
                ->assertStatus(400)->assertExactJson(['error' => 'Invalid user data']);
        }
        foreach ([true, false, 1, 0] as $status) {
            $this->putJson("/api/users/{$id}", ['is_active' => $status] + $profile)->assertOk();
            $this->assertSame((bool) $status, $target->fresh()->is_active);
        }
    }

    public function test_duplicate_email_on_create_and_update_and_missing_targets(): void
    {
        $actor = $this->staff();
        $target = User::factory()->create();
        $email = ' '.strtoupper($actor->email).' ';
        $this->postJson('/api/users', ['email' => $email] + $this->creation())
            ->assertStatus(409)->assertExactJson(['error' => 'Email already exists']);
        $edit = $this->profile($target, ['email' => $email, 'is_active' => false]);
        $this->putJson("/api/users/{$target->id}", $edit)
            ->assertStatus(409)->assertExactJson(['error' => 'Email already exists']);
        $this->assertDatabaseHas('users', ['id' => $target->id, 'email' => $target->email, 'is_active' => 1]);
        $this->assertDatabaseCount('users', 2);
        foreach (['2147483647', '2147483648', str_repeat('9', 50)] as $id) {
            $this->putJson("/api/users/{$id}", $edit)->assertNotFound()
                ->assertExactJson(['error' => 'User not found']);
            $this->deleteJson("/api/users/{$id}")->assertNotFound()
                ->assertExactJson(['error' => 'User not found']);
        }
        foreach (['0', '01', '-1', 'abc', '1.2'] as $id) {
            $this->deleteJson("/api/users/{$id}")->assertNotFound();
        }
    }
}
