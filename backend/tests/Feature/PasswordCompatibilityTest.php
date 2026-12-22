<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordCompatibilityTest extends TestCase
{
    /**
     * Demonstration credentials generated using Node.js bcrypt.
     * These credentials belong exclusively to automated testing.
     */
    private const PASSWORD = 'CompatibilityTest123!';

    private const NODE_HASH =
        '$2b$12$4i4JcXkgShbykDF0Uydax.7JzuGNjnV/aNzO0D2s1jOwqjvXhVy46';

    /**
     * Simulate an existing database record without invoking
     * Eloquent's password hashing cast or writing to MySQL.
     */
    private function legacyUser(): User
    {
        $user = new User();

        $user->setRawAttributes([
            'id' => 1,
            'name' => 'Compatibility Test',
            'email' => 'compatibility@example.com',
            'password_hash' => self::NODE_HASH,
            'role' => 'borrower',
            'is_active' => 1,
        ], true);

        return $user;
    }

    public function test_legacy_bcrypt_prefix_is_normalized(): void
    {
        $user = $this->legacyUser();

        $hash = $user->getAuthPassword();

        $this->assertIsString($hash);
        $this->assertStringStartsWith('$2y$', $hash);

        $this->assertSame(
            substr(self::NODE_HASH, 4),
            substr($hash, 4)
        );
    }

    public function test_correct_legacy_password_is_accepted(): void
    {
        $user = $this->legacyUser();

        $this->assertTrue(
            Hash::check(self::PASSWORD, $user->getAuthPassword())
        );
    }

    public function test_incorrect_legacy_password_is_rejected(): void
    {
        $user = $this->legacyUser();

        $this->assertFalse(
            Hash::check('IncorrectPassword!', $user->getAuthPassword())
        );
    }

    public function test_legacy_hash_attributes_remain_unchanged(): void
    {
        $user = $this->legacyUser();

        $originalAttributes = $user->getAttributes();

        $user->getAuthPassword();

        $this->assertSame(
            self::NODE_HASH,
            $user->getRawOriginal('password_hash')
        );

        $this->assertSame(
            self::NODE_HASH,
            $user->password_hash
        );

        $this->assertSame(
            $originalAttributes,
            $user->getAttributes()
        );

        $this->assertFalse($user->isDirty());
    }

    public function test_matching_bcrypt_cost_does_not_require_rehashing(): void
    {
        $user = $this->legacyUser();

        $hash = $user->getAuthPassword();

        $this->assertIsString($hash);

        $information = password_get_info($hash);

        $this->assertSame('bcrypt', $information['algoName']);
        $this->assertSame(12, $information['options']['cost']);

        $this->assertFalse(
            Hash::needsRehash($hash, ['rounds' => 12])
        );
    }

    public function test_native_laravel_password_hash_remains_unchanged(): void
    {
        $hash = Hash::make(self::PASSWORD);

        $user = new User();

        $user->setRawAttributes([
            'password_hash' => $hash,
        ], true);

        $this->assertSame($hash, $user->getAuthPassword());

        $this->assertTrue(
            Hash::check(self::PASSWORD, $user->getAuthPassword())
        );

        $this->assertFalse(
            Hash::check('IncorrectPassword!', $user->getAuthPassword())
        );

        $this->assertFalse($user->isDirty());
    }

    public function test_password_hash_is_excluded_from_serialization(): void
    {
        $user = $this->legacyUser();

        $this->assertArrayNotHasKey(
            'password_hash',
            $user->toArray()
        );

        $this->assertStringNotContainsString(
            'password_hash',
            $user->toJson()
        );

        $this->assertStringNotContainsString(
            self::NODE_HASH,
            $user->toJson()
        );

        $this->assertStringNotContainsString(
            $user->getAuthPassword(),
            $user->toJson()
        );
    }
}
