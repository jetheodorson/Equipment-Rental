<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuthBridgeNonceMigrationTest extends TestCase
{
    private const TABLE = 'auth_bridge_nonces';

    private const MIGRATION =
        '2026_12_27_023538_create_auth_bridge_nonces_table';

    private const BASELINE =
        '2026_12_19_044708_establish_equipment_rental_baseline';

    /**
     * Prepare a clean, isolated MySQL database before each test.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertIsolatedTestDatabase();

        $this->resetIsolatedTestDatabase();

        $this->artisan('migrate', [
            '--force' => true,
        ])->assertSuccessful();
    }

    /**
     * Verify successful migration and registration.
     */
    public function test_nonce_table_is_created_and_registered(): void
    {
        $this->assertTrue(Schema::hasTable(self::TABLE));

        $this->assertDatabaseHas('migrations', [
            'migration' => self::BASELINE,
        ]);

        $this->assertDatabaseHas('migrations', [
            'migration' => self::MIGRATION,
        ]);

        $this->assertDatabaseCount(self::TABLE, 0);
    }

    /**
     * Verify that only the required columns exist.
     */
    public function test_nonce_table_contains_expected_columns(): void
    {
        $this->assertSame(
            ['nonce', 'expires_at'],
            Schema::getColumnListing(self::TABLE)
        );
    }

    /**
     * Verify transactional InnoDB storage.
     */
    public function test_nonce_table_uses_innodb(): void
    {
        $table = DB::selectOne(
            'SELECT ENGINE AS storage_engine
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
             AND TABLE_NAME = ?',
            [self::TABLE]
        );

        $this->assertNotNull($table);
        $this->assertSame('InnoDB', $table->storage_engine);
    }

    /**
     * Verify nonce storage length, encoding, and primary key.
     */
    public function test_nonce_column_has_expected_definition(): void
    {
        $column = DB::selectOne(
            'SELECT
                DATA_TYPE AS data_type,
                CHARACTER_MAXIMUM_LENGTH AS maximum_length,
                CHARACTER_SET_NAME AS character_set,
                COLLATION_NAME AS collation_name,
                IS_NULLABLE AS is_nullable,
                COLUMN_KEY AS column_key
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
             AND TABLE_NAME = ?
             AND COLUMN_NAME = ?',
            [self::TABLE, 'nonce']
        );

        $this->assertNotNull($column);
        $this->assertSame('char', $column->data_type);
        $this->assertSame(32, (int) $column->maximum_length);
        $this->assertSame('ascii', $column->character_set);
        $this->assertSame('ascii_bin', $column->collation_name);
        $this->assertSame('NO', $column->is_nullable);
        $this->assertSame('PRI', $column->column_key);
    }

    /**
     * Verify unsigned Unix timestamp storage.
     */
    public function test_expiration_column_has_expected_definition(): void
    {
        $column = DB::selectOne(
            'SELECT
                COLUMN_TYPE AS column_type,
                IS_NULLABLE AS is_nullable
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
             AND TABLE_NAME = ?
             AND COLUMN_NAME = ?',
            [self::TABLE, 'expires_at']
        );

        $this->assertNotNull($column);
        $this->assertSame('bigint unsigned', $column->column_type);
        $this->assertSame('NO', $column->is_nullable);
    }

    /**
     * Verify the expiration cleanup index.
     */
    public function test_expiration_index_exists(): void
    {
        $index = DB::selectOne(
            'SELECT
                COLUMN_NAME AS column_name,
                NON_UNIQUE AS non_unique,
                INDEX_TYPE AS index_type
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
             AND TABLE_NAME = ?
             AND INDEX_NAME = ?',
            [
                self::TABLE,
                'auth_bridge_nonces_expires_at_index',
            ]
        );

        $this->assertNotNull($index);
        $this->assertSame('expires_at', $index->column_name);
        $this->assertSame(1, (int) $index->non_unique);
        $this->assertSame('BTREE', $index->index_type);
    }

    /**
     * Verify a valid nonce can be persisted.
     */
    public function test_valid_nonce_can_be_stored(): void
    {
        $record = [
            'nonce' => bin2hex(random_bytes(16)),
            'expires_at' => 1800000030,
        ];

        DB::table(self::TABLE)->insert($record);

        $this->assertDatabaseHas(self::TABLE, $record);
        $this->assertDatabaseCount(self::TABLE, 1);
    }

    /**
     * Verify duplicate nonce insertion is rejected by MySQL.
     */
    public function test_duplicate_nonce_is_rejected(): void
    {
        $nonce = bin2hex(random_bytes(16));

        $original = [
            'nonce' => $nonce,
            'expires_at' => 1800000030,
        ];

        DB::table(self::TABLE)->insert($original);

        try {
            DB::table(self::TABLE)->insert([
                'nonce' => $nonce,
                'expires_at' => 1800000060,
            ]);

            $this->fail('Duplicate nonce was unexpectedly accepted.');
        } catch (QueryException $exception) {
            $this->assertSame(
                1062,
                (int) $exception->errorInfo[1]
            );
        }

        $this->assertDatabaseCount(self::TABLE, 1);
        $this->assertDatabaseHas(self::TABLE, $original);
    }

    /**
     * Verify distinct nonces can share an expiration timestamp.
     */
    public function test_distinct_nonces_can_share_expiration(): void
    {
        DB::table(self::TABLE)->insert([
            [
                'nonce' => str_repeat('ab', 16),
                'expires_at' => 1800000030,
            ],
            [
                'nonce' => str_repeat('cd', 16),
                'expires_at' => 1800000030,
            ],
        ]);

        $this->assertDatabaseCount(self::TABLE, 2);
    }

    /**
     * Verify repeated migration execution preserves consumed nonces.
     */
    public function test_repeated_migration_preserves_nonce_records(): void
    {
        $record = [
            'nonce' => bin2hex(random_bytes(16)),
            'expires_at' => 1800000030,
        ];

        DB::table(self::TABLE)->insert($record);

        $this->artisan('migrate', [
            '--force' => true,
        ])->assertSuccessful();

        $this->assertDatabaseHas(self::TABLE, $record);
        $this->assertDatabaseCount(self::TABLE, 1);

        $this->assertSame(
            1,
            DB::table('migrations')
                ->where('migration', self::MIGRATION)
                ->count()
        );
    }

    /**
     * Verify independent rollback preserves the application baseline
     * and existing user records.
     */
    public function test_nonce_rollback_preserves_application_data(): void
    {
        $user = User::factory()->create();

        $before = DB::table('users')
            ->where('id', $user->id)
            ->first();

        $this->assertNotNull($before);

        $this->artisan('migrate:rollback', [
            '--step' => 1,
            '--force' => true,
        ])->assertSuccessful();

        $this->assertFalse(Schema::hasTable(self::TABLE));

        $this->assertDatabaseMissing('migrations', [
            'migration' => self::MIGRATION,
        ]);

        $this->assertDatabaseHas('migrations', [
            'migration' => self::BASELINE,
        ]);

        foreach ([
            'users',
            'equipment',
            'loans',
            'app_setup',
            'schema_migrations',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }

        $after = DB::table('users')
            ->where('id', $user->id)
            ->first();

        $this->assertEquals($before, $after);
    }

    /**
     * Verify the nonce migration can be reapplied after rollback.
     */
    public function test_nonce_migration_can_be_reapplied(): void
    {
        $this->artisan('migrate:rollback', [
            '--step' => 1,
            '--force' => true,
        ])->assertSuccessful();

        $this->assertFalse(Schema::hasTable(self::TABLE));

        $this->artisan('migrate', [
            '--force' => true,
        ])->assertSuccessful();

        $this->assertTrue(Schema::hasTable(self::TABLE));

        $this->assertDatabaseHas('migrations', [
            'migration' => self::MIGRATION,
        ]);

        $this->assertDatabaseCount(self::TABLE, 0);
    }
}
