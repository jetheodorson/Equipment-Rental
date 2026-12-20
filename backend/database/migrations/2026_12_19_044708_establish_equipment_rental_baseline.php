<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Existing Equipment Rental application tables.
     */
    private const APPLICATION_TABLES = [
        'app_setup',
        'users',
        'equipment',
        'loans',
        'schema_migrations',
    ];

    /**
     * Expected application columns at the Laravel migration baseline.
     */
    private const EXPECTED_COLUMNS = [
        'app_setup' => [
            'id',
            'created_at',
        ],

        'schema_migrations' => [
            'id',
            'filename',
            'applied_at',
        ],

        'users' => [
            'id',
            'name',
            'email',
            'password_hash',
            'role',
            'is_active',
            'created_at',
            'updated_at',
        ],

        'equipment' => [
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

        'loans' => [
            'id',
            'borrower_id',
            'equipment_id',
            'checkout_date',
            'due_date',
            'return_date',
            'return_condition',
            'active_equipment_id',
            'created_at',
            'updated_at',
            'return_condition_notes',
        ],
    ];

    /**
     * Establish the Equipment Rental database baseline.
     */
    public function up(): void
    {
        $existingTables = array_filter(
            self::APPLICATION_TABLES,
            fn (string $table): bool => Schema::hasTable($table)
        );

        if (count($existingTables) === 0) {
            $this->createFreshSchema();

            return;
        }

        if (count($existingTables) !== count(self::APPLICATION_TABLES)) {
            throw new RuntimeException(
                'Incomplete Equipment Rental database schema detected. '
                . 'Migration stopped to prevent unintended data loss.'
            );
        }

        $this->validateExistingSchema();
    }

    /**
     * Create the application schema for a fresh installation.
     */
    private function createFreshSchema(): void
    {
        // Remove this guard once all baseline tables are implemented.
        throw new RuntimeException(
            'Fresh schema creation is not yet complete.'
        );

        $this->createAppSetupTable();
        $this->createSchemaMigrationsTable();
        $this->createUsersTable();
        $this->createEquipmentTable();
        $this->createLoansTable();
    }

    /**
     * Preserve the original application initialization table.
     */
    private function createAppSetupTable(): void
    {
        Schema::create('app_setup', function (Blueprint $table) {
            $table->integer('id', true);
            $table->timestamp('created_at')
                ->nullable()
                ->useCurrent();
        });
    }

    /**
     * Preserve the historical Express migration ledger structure.
     */
    private function createSchemaMigrationsTable(): void
    {
        Schema::create('schema_migrations', function (Blueprint $table) {
            $table->integer('id', true);
            $table->string('filename', 255)->unique();
            $table->timestamp('applied_at')->useCurrent();
        });
    }

    /**
     * Create user accounts with the existing roles and account defaults.
     */
    private function createUsersTable(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->integer('id', true);
            $table->string('name', 100);
            $table->string('email', 255)->unique('email');
            $table->string('password_hash', 255);

            $table->enum('role', [
                'borrower',
                'lab_staff',
                'department_lead',
            ])->default('borrower');

            $table->boolean('is_active')->default(true);

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')
                ->useCurrent()
                ->useCurrentOnUpdate();
        });
    }

    /**
     * Create the equipment inventory table.
     */
    private function createEquipmentTable(): void
    {
        Schema::create('equipment', function (Blueprint $table) {
            $table->integer('id', true);

            // Equipment identification and description.
            $table->string('name', 150);
            $table->string('asset_tag', 100)->unique('asset_tag');
            $table->text('description')->nullable();
            $table->string('location', 150)->nullable();

            // Equipment availability.
            $table->enum('status', [
                'available',
                'checked_out',
                'maintenance',
                'retired',
            ])->default('available');

            // Physical condition of the equipment.
            $table->enum('equipment_condition', [
                'excellent',
                'good',
                'fair',
                'poor',
                'damaged',
            ])->default('good');

            // MySQL-managed timestamps.
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')
                ->useCurrent()
                ->useCurrentOnUpdate();

            // Inventory search index.
            $table->index('status', 'idx_equipment_status');
        });
    }

    /**
     * Create the loans table with existing database-level
     * relationships, constraints, and checkout protections.
     */
    private function createLoansTable(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE loans (
                id INT AUTO_INCREMENT PRIMARY KEY,

                -- Borrower and equipment relationships.
                borrower_id INT NOT NULL,
                equipment_id INT NOT NULL,

                -- Loan dates and timestamps.
                checkout_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                due_date DATE NOT NULL,
                return_date DATETIME DEFAULT NULL,

                -- Equipment return condition.
                return_condition ENUM(
                    'excellent',
                    'good',
                    'fair',
                    'poor',
                    'damaged',
                    'working',
                    'missing_parts'
                ) DEFAULT NULL,

                -- Prevent multiple active loans for the same equipment.
                active_equipment_id INT GENERATED ALWAYS AS (
                    CASE
                        WHEN return_date IS NULL THEN equipment_id
                        ELSE NULL
                    END
                ) STORED,

                -- MySQL-managed timestamps.
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                    ON UPDATE CURRENT_TIMESTAMP,

                -- Optional staff return notes.
                return_condition_notes TEXT DEFAULT NULL,

                -- Preserve borrower history.
                CONSTRAINT fk_loans_borrower
                    FOREIGN KEY (borrower_id)
                    REFERENCES users(id)
                    ON DELETE RESTRICT,

                -- Preserve equipment history.
                CONSTRAINT fk_loans_equipment
                    FOREIGN KEY (equipment_id)
                    REFERENCES equipment(id)
                    ON DELETE RESTRICT,

                -- Prevent invalid loan dates.
                CONSTRAINT chk_loans_due_date
                    CHECK (due_date >= DATE(checkout_date)),

                CONSTRAINT chk_loans_return_date
                    CHECK (
                        return_date IS NULL
                        OR return_date >= checkout_date
                    ),

                -- Loan lookup indexes.
                INDEX idx_loans_borrower (borrower_id),
                INDEX idx_loans_equipment (equipment_id),
                INDEX idx_loans_due_date (due_date),

                -- Enforce one active loan per equipment item.
                UNIQUE KEY uq_loans_active_equipment (active_equipment_id)
            ) ENGINE=InnoDB
            SQL);
    }

    /**
     * Validate an existing database before adopting it.
     */
    private function validateExistingSchema(): void
    {
        $this->validateMigrationHistory();
        $this->validateTableColumns();

        // Additional schema validation will be implemented next.
        throw new RuntimeException(
            'Existing schema validation is not yet complete.'
        );
    }

    /**
     * Verify that the existing Express migration history
     * matches the expected application baseline.
     */
    private function validateMigrationHistory(): void
    {
        $expectedMigrations = [
            '001_initial.sql',
            '002_create_users.sql',
            '003_create_equipment.sql',
            '004_create_loans.sql',
            '005_add_admin_user.sql',
            '009_add_return_condition_notes.sql',
            '010_add_equipment_location.sql',
            '011_change_loan_due_date.sql',
        ];

        if (!Schema::hasColumns('schema_migrations', [
            'id',
            'filename',
            'applied_at',
        ])) {
            throw new RuntimeException(
                'Invalid Express migration ledger structure.'
            );
        }

        $appliedMigrations = DB::table('schema_migrations')
            ->orderBy('filename')
            ->pluck('filename')
            ->all();

        $missingMigrations = array_diff(
            $expectedMigrations,
            $appliedMigrations
        );

        $unexpectedMigrations = array_diff(
            $appliedMigrations,
            $expectedMigrations
        );

        if (!empty($missingMigrations)) {
            throw new RuntimeException(
                'Missing historical migrations: '
                . implode(', ', $missingMigrations)
            );
        }

        if (!empty($unexpectedMigrations)) {
            throw new RuntimeException(
                'Unexpected historical migrations: '
                . implode(', ', $unexpectedMigrations)
            );
        }

        if (count($appliedMigrations) !== count($expectedMigrations)) {
            throw new RuntimeException(
                'Duplicate historical migration records detected.'
            );
        }
    }

    /**
     * Verify that existing tables contain exactly the expected
     * baseline columns without requiring a specific column order.
     */
    private function validateTableColumns(): void
    {
        $errors = [];

        foreach (self::EXPECTED_COLUMNS as $table => $expectedColumns) {
            $actualColumns = Schema::getColumnListing($table);

            $missingColumns = array_diff(
                $expectedColumns,
                $actualColumns
            );

            $unexpectedColumns = array_diff(
                $actualColumns,
                $expectedColumns
            );

            if (!empty($missingColumns)) {
                $errors[] = "Missing columns in {$table}: "
                    . implode(', ', $missingColumns);
            }

            if (!empty($unexpectedColumns)) {
                $errors[] = "Unexpected columns in {$table}: "
                    . implode(', ', $unexpectedColumns);
            }
        }

        if (!empty($errors)) {
            throw new RuntimeException(
                'Equipment Rental column validation failed:'
                . PHP_EOL
                . implode(PHP_EOL, $errors)
            );
        }
    }

    /**
     * Prevent accidental removal of inherited application tables.
     */
    public function down(): void
    {
        throw new RuntimeException(
            'Automatic baseline rollback is disabled to protect application data.'
        );
    }
};