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
     * Expected MySQL column definitions at the Laravel migration baseline.
     */
    private const EXPECTED_COLUMNS = [
        'app_setup' => [
            'id' => 'int',
            'created_at' => 'timestamp',
        ],

        'schema_migrations' => [
            'id' => 'int',
            'filename' => 'varchar(255)',
            'applied_at' => 'timestamp',
        ],

        'users' => [
            'id' => 'int',
            'name' => 'varchar(100)',
            'email' => 'varchar(255)',
            'password_hash' => 'varchar(255)',
            'role' => "enum('borrower','lab_staff','department_lead')",
            'is_active' => 'tinyint(1)',
            'created_at' => 'timestamp',
            'updated_at' => 'timestamp',
        ],

        'equipment' => [
            'id' => 'int',
            'name' => 'varchar(150)',
            'asset_tag' => 'varchar(100)',
            'description' => 'text',
            'location' => 'varchar(150)',
            'status' => "enum('available','checked_out','maintenance','retired')",
            'equipment_condition' => "enum('excellent','good','fair','poor','damaged')",
            'created_at' => 'timestamp',
            'updated_at' => 'timestamp',
        ],

        'loans' => [
            'id' => 'int',
            'borrower_id' => 'int',
            'equipment_id' => 'int',
            'checkout_date' => 'datetime',
            'due_date' => 'date',
            'return_date' => 'datetime',
            'return_condition' => "enum('excellent','good','fair','poor','damaged','working','missing_parts')",
            'active_equipment_id' => 'int',
            'created_at' => 'timestamp',
            'updated_at' => 'timestamp',
            'return_condition_notes' => 'text',
        ],
    ];

    /**
     * Columns permitted to contain NULL values.
     * All other application columns must be NOT NULL.
     */
    private const NULLABLE_COLUMNS = [
        'app_setup' => [
            'created_at',
        ],

        'equipment' => [
            'description',
            'location',
        ],

        'loans' => [
            'return_date',
            'return_condition',
            'active_equipment_id',
            'return_condition_notes',
        ],
    ];

    /**
     * Expected non-NULL database default values.
     * All other columns must report a NULL default.
     */
    private const COLUMN_DEFAULTS = [
        'app_setup' => [
            'created_at' => 'CURRENT_TIMESTAMP',
        ],

        'schema_migrations' => [
            'applied_at' => 'CURRENT_TIMESTAMP',
        ],

        'users' => [
            'role' => 'borrower',
            'is_active' => '1',
            'created_at' => 'CURRENT_TIMESTAMP',
            'updated_at' => 'CURRENT_TIMESTAMP',
        ],

        'equipment' => [
            'status' => 'available',
            'equipment_condition' => 'good',
            'created_at' => 'CURRENT_TIMESTAMP',
            'updated_at' => 'CURRENT_TIMESTAMP',
        ],

        'loans' => [
            'checkout_date' => 'CURRENT_TIMESTAMP',
            'created_at' => 'CURRENT_TIMESTAMP',
            'updated_at' => 'CURRENT_TIMESTAMP',
        ],
    ];

    /**
     * Expected primary, unique, and secondary indexes.
     * Column order is significant for composite indexes.
     */
    private const EXPECTED_INDEXES = [
        'app_setup' => [
            'PRIMARY' => [
                'columns' => ['id'],
                'unique' => true,
            ],
        ],

        'schema_migrations' => [
            'PRIMARY' => [
                'columns' => ['id'],
                'unique' => true,
            ],
            'filename' => [
                'columns' => ['filename'],
                'unique' => true,
            ],
        ],

        'users' => [
            'PRIMARY' => [
                'columns' => ['id'],
                'unique' => true,
            ],
            'email' => [
                'columns' => ['email'],
                'unique' => true,
            ],
        ],

        'equipment' => [
            'PRIMARY' => [
                'columns' => ['id'],
                'unique' => true,
            ],
            'asset_tag' => [
                'columns' => ['asset_tag'],
                'unique' => true,
            ],
            'idx_equipment_status' => [
                'columns' => ['status'],
                'unique' => false,
            ],
        ],

        'loans' => [
            'PRIMARY' => [
                'columns' => ['id'],
                'unique' => true,
            ],
            'idx_loans_borrower' => [
                'columns' => ['borrower_id'],
                'unique' => false,
            ],
            'idx_loans_equipment' => [
                'columns' => ['equipment_id'],
                'unique' => false,
            ],
            'idx_loans_due_date' => [
                'columns' => ['due_date'],
                'unique' => false,
            ],
            'uq_loans_active_equipment' => [
                'columns' => ['active_equipment_id'],
                'unique' => true,
            ],
        ],
    ];

    /**
     * Expected foreign key relationships and referential actions.
     */
    private const EXPECTED_FOREIGN_KEYS = [
        'loans' => [
            'fk_loans_borrower' => [
                'columns' => ['borrower_id'],
                'referenced_table' => 'users',
                'referenced_columns' => ['id'],
                'on_delete' => 'RESTRICT',
                'on_update' => 'NO ACTION',
            ],

            'fk_loans_equipment' => [
                'columns' => ['equipment_id'],
                'referenced_table' => 'equipment',
                'referenced_columns' => ['id'],
                'on_delete' => 'RESTRICT',
                'on_update' => 'NO ACTION',
            ],
        ],
    ];

    /**
     * Expected database-level CHECK constraints.
     * Preserve the final loan date validation rules.
     */
    private const EXPECTED_CHECK_CONSTRAINTS = [
        'loans' => [
            'chk_loans_due_date' => [
                'expression' => 'due_date >= DATE(checkout_date)',
                'enforced' => 'YES',
            ],

            'chk_loans_return_date' => [
                'expression' => 'return_date IS NULL OR return_date >= checkout_date',
                'enforced' => 'YES',
            ],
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
            $this->validateBaselineStructure();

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
     * Apply consistent MySQL storage and character settings
     * to fresh application tables.
     */
    private function configureTable(Blueprint $table): void
    {
        $table->engine('InnoDB');
        $table->charset('utf8mb4');
        $table->collation('utf8mb4_0900_ai_ci');
    }

    /**
     * Preserve the original application initialization table.
     */
    private function createAppSetupTable(): void
    {
        Schema::create('app_setup', function (Blueprint $table) {
            $this->configureTable($table);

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
            $this->configureTable($table);

            $table->integer('id', true);
            $table->string('filename', 255)->unique('filename');
            $table->timestamp('applied_at')->useCurrent();
        });
    }

    /**
     * Create user accounts with the existing roles and account defaults.
     */
    private function createUsersTable(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $this->configureTable($table);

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
            $this->configureTable($table);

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
            DEFAULT CHARSET=utf8mb4
            COLLATE=utf8mb4_0900_ai_ci
            SQL);
    }

    /**
     * Validate an existing Express database before Laravel adoption.
     */
    private function validateExistingSchema(): void
    {
        $this->validateMigrationHistory();
        $this->validateBaselineStructure();

        // Remove this guard after baseline validation is finalized.
        throw new RuntimeException(
            'Existing schema validation is not yet complete.'
        );
    }

    /**
     * Verify the application schema shared by fresh installations
     * and existing database adoption.
     */
    private function validateBaselineStructure(): void
    {
        $this->validateTableProperties();
        $this->validateTableColumns();
        $this->validateIndexes();
        $this->validateForeignKeys();
        $this->validateCheckConstraints();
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
     * Verify baseline application table storage engines
     * and default character collations.
     */
    private function validateTableProperties(): void
    {
        $errors = [];

        $tables = DB::table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->whereIn('TABLE_NAME', self::APPLICATION_TABLES)
            ->get([
                'TABLE_NAME',
                'TABLE_TYPE',
                'ENGINE',
                'TABLE_COLLATION',
            ])
            ->keyBy('TABLE_NAME');

        foreach (self::APPLICATION_TABLES as $table) {
            $metadata = $tables->get($table);

            if ($metadata === null) {
                $errors[] = "Missing application table: {$table}";

                continue;
            }

            if ($metadata->TABLE_TYPE !== 'BASE TABLE') {
                $errors[] = "Unexpected table type for {$table}: "
                    . $metadata->TABLE_TYPE;
            }

            if ($metadata->ENGINE !== 'InnoDB') {
                $errors[] = "Storage engine mismatch for {$table}: "
                    . "expected InnoDB, found {$metadata->ENGINE}";
            }

            if ($metadata->TABLE_COLLATION !== 'utf8mb4_0900_ai_ci') {
                $errors[] = "Collation mismatch for {$table}: "
                    . "expected utf8mb4_0900_ai_ci, "
                    . "found {$metadata->TABLE_COLLATION}";
            }
        }

        if (!empty($errors)) {
            throw new RuntimeException(
                'Equipment Rental table property validation failed:'
                . PHP_EOL
                . implode(PHP_EOL, $errors)
            );
        }
    }

    /**
     * Verify application column names, data types,
     * nullability, and database default values.
     */
    private function validateTableColumns(): void
    {
        $errors = [];

        foreach (self::EXPECTED_COLUMNS as $table => $definitions) {
            $actualDefinitions = DB::table('information_schema.COLUMNS')
                ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
                ->where('TABLE_NAME', $table)
                ->get([
                    'COLUMN_NAME',
                    'COLUMN_TYPE',
                    'IS_NULLABLE',
                    'COLUMN_DEFAULT',
                    'EXTRA',
                    'GENERATION_EXPRESSION',
                ])
                ->keyBy('COLUMN_NAME')
                ->all();

            $expectedColumns = array_keys($definitions);
            $actualColumns = array_keys($actualDefinitions);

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

            foreach ($definitions as $column => $expectedType) {
                if (!array_key_exists($column, $actualDefinitions)) {
                    continue;
                }

                $metadata = $actualDefinitions[$column];

                // Validate MySQL column types and definitions.
                if ($metadata->COLUMN_TYPE !== $expectedType) {
                    $errors[] = "Column type mismatch for {$table}.{$column}: "
                        . "expected {$expectedType}, found {$metadata->COLUMN_TYPE}";
                }

                // Validate whether the column permits NULL values.
                $expectedNullable = in_array(
                    $column,
                    self::NULLABLE_COLUMNS[$table] ?? [],
                    true
                ) ? 'YES' : 'NO';

                if ($metadata->IS_NULLABLE !== $expectedNullable) {
                    $errors[] = "Nullability mismatch for {$table}.{$column}: "
                        . "expected {$expectedNullable}, found {$metadata->IS_NULLABLE}";
                }

                // Validate database-managed default values.
                $expectedDefault = self::COLUMN_DEFAULTS[$table][$column] ?? null;
                $actualDefault = $metadata->COLUMN_DEFAULT;

                // Normalize equivalent timestamp default representations.
                if (
                    $expectedDefault === 'CURRENT_TIMESTAMP'
                    && is_string($actualDefault)
                    && in_array(strtoupper($actualDefault), [
                        'CURRENT_TIMESTAMP',
                        'CURRENT_TIMESTAMP()',
                    ], true)
                ) {
                    $actualDefault = 'CURRENT_TIMESTAMP';
                }

                if ($actualDefault !== $expectedDefault) {
                    $errors[] = "Default value mismatch for {$table}.{$column}: "
                        . 'expected ' . var_export($expectedDefault, true)
                        . ', found ' . var_export($actualDefault, true);
                }
                // Normalize additional MySQL column attributes.
                $extra = strtolower($metadata->EXTRA);

                // Every baseline table uses an auto-incrementing id.
                $expectedAutoIncrement = $column === 'id';
                $actualAutoIncrement = str_contains($extra, 'auto_increment');

                if ($actualAutoIncrement !== $expectedAutoIncrement) {
                    $errors[] = "AUTO_INCREMENT mismatch for {$table}.{$column}: "
                        . 'expected ' . var_export($expectedAutoIncrement, true)
                        . ', found ' . var_export($actualAutoIncrement, true);
                }

                // Only application updated_at columns update automatically.
                $expectedAutoUpdate = $column === 'updated_at';
                $actualAutoUpdate = str_contains(
                    $extra,
                    'on update current_timestamp'
                );

                if ($actualAutoUpdate !== $expectedAutoUpdate) {
                    $errors[] = "Automatic timestamp update mismatch for {$table}.{$column}: "
                        . 'expected ' . var_export($expectedAutoUpdate, true)
                        . ', found ' . var_export($actualAutoUpdate, true);
                }
                // Validate generated column properties.
                $expectedGenerated = $table === 'loans'
                    && $column === 'active_equipment_id';

                $isStored = str_contains($extra, 'stored generated');
                $isVirtual = str_contains($extra, 'virtual generated');

                if ($expectedGenerated) {
                    if (!$isStored || $isVirtual) {
                        $errors[] = "Expected STORED generated column: "
                            . "{$table}.{$column}";
                    }

                    // Normalize MySQL expression formatting.
                    $expression = strtolower(
                        trim($metadata->GENERATION_EXPRESSION ?? '')
                    );

                    $expression = str_replace('`', '', $expression);

                    $expression = preg_replace(
                        '/\s+/',
                        ' ',
                        $expression
                    );

                    // Verify the active equipment checkout expression.
                    $pattern = '/^\(?\s*case\s+when\s+\(?\s*return_date\s+is\s+null'
                        . '\s*\)?\s+then\s+equipment_id\s+else\s+null\s+end\s*\)?$/';

                    if (preg_match($pattern, $expression) !== 1) {
                        $errors[] = "Generated expression mismatch for {$table}.{$column}: "
                            . "found {$expression}";
                    }
                } elseif ($isStored || $isVirtual) {
                    $errors[] = "Unexpected generated column: {$table}.{$column}";
                }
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
     * Verify primary keys, unique indexes, secondary indexes,
     * and indexed column ordering.
     */
    private function validateIndexes(): void
    {
        $errors = [];

        foreach (self::EXPECTED_INDEXES as $table => $expectedIndexes) {
            $rows = DB::table('information_schema.STATISTICS')
                ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
                ->where('TABLE_NAME', $table)
                ->orderBy('INDEX_NAME')
                ->orderBy('SEQ_IN_INDEX')
                ->get([
                    'INDEX_NAME',
                    'COLUMN_NAME',
                    'NON_UNIQUE',
                    'SUB_PART',
                    'INDEX_TYPE',
                    'IS_VISIBLE',
                    'COLLATION',
                ]);

            $actualIndexes = [];

            foreach ($rows as $row) {
                $name = $row->INDEX_NAME;

                $actualIndexes[$name]['columns'][] = $row->COLUMN_NAME;
                $actualIndexes[$name]['unique'] = (int) $row->NON_UNIQUE === 0;

                // Baseline indexes use complete columns.
                if ($row->SUB_PART !== null) {
                    $errors[] = "Unexpected prefix index: {$table}.{$name}";
                }

                // All baseline indexes use BTREE.
                if (strtoupper($row->INDEX_TYPE) !== 'BTREE') {
                    $errors[] = "Unexpected index type for {$table}.{$name}: "
                        . $row->INDEX_TYPE;
                }

                // Baseline indexes must remain visible.
                if ($row->IS_VISIBLE !== 'YES') {
                    $errors[] = "Invisible index detected: {$table}.{$name}";
                }

                // Baseline indexes use ascending column order.
                if ($row->COLLATION !== 'A') {
                    $errors[] = "Unexpected index ordering for {$table}.{$name}";
                }
            }

            $missingIndexes = array_diff(
                array_keys($expectedIndexes),
                array_keys($actualIndexes)
            );

            $unexpectedIndexes = array_diff(
                array_keys($actualIndexes),
                array_keys($expectedIndexes)
            );

            if (!empty($missingIndexes)) {
                $errors[] = "Missing indexes in {$table}: "
                    . implode(', ', $missingIndexes);
            }

            if (!empty($unexpectedIndexes)) {
                $errors[] = "Unexpected indexes in {$table}: "
                    . implode(', ', $unexpectedIndexes);
            }

            foreach ($expectedIndexes as $name => $expected) {
                if (!isset($actualIndexes[$name])) {
                    continue;
                }

                $actual = $actualIndexes[$name];

                if ($actual['columns'] !== $expected['columns']) {
                    $errors[] = "Index column mismatch for {$table}.{$name}: "
                        . 'expected ' . implode(', ', $expected['columns'])
                        . ', found ' . implode(', ', $actual['columns']);
                }

                if ($actual['unique'] !== $expected['unique']) {
                    $errors[] = "Index uniqueness mismatch for {$table}.{$name}: "
                        . 'expected ' . var_export($expected['unique'], true)
                        . ', found ' . var_export($actual['unique'], true);
                }
            }
        }

        if (!empty($errors)) {
            throw new RuntimeException(
                'Equipment Rental index validation failed:'
                . PHP_EOL
                . implode(PHP_EOL, $errors)
            );
        }
    }

    /**
     * Verify foreign key relationships, referenced columns,
     * and referential actions across all application tables.
     */
    private function validateForeignKeys(): void
    {
        $errors = [];
        $database = DB::connection()->getDatabaseName();

        $rows = DB::table('information_schema.KEY_COLUMN_USAGE as kcu')
            ->join(
                'information_schema.REFERENTIAL_CONSTRAINTS as rc',
                function ($join) {
                    $join->on('kcu.CONSTRAINT_SCHEMA', '=', 'rc.CONSTRAINT_SCHEMA')
                        ->on('kcu.CONSTRAINT_NAME', '=', 'rc.CONSTRAINT_NAME')
                        ->on('kcu.TABLE_NAME', '=', 'rc.TABLE_NAME');
                }
            )
            ->where('kcu.TABLE_SCHEMA', $database)
            ->whereIn('kcu.TABLE_NAME', self::APPLICATION_TABLES)
            ->whereNotNull('kcu.REFERENCED_TABLE_NAME')
            ->orderBy('kcu.TABLE_NAME')
            ->orderBy('kcu.CONSTRAINT_NAME')
            ->orderBy('kcu.ORDINAL_POSITION')
            ->get([
                'kcu.TABLE_NAME',
                'kcu.CONSTRAINT_NAME',
                'kcu.COLUMN_NAME',
                'kcu.REFERENCED_TABLE_SCHEMA',
                'kcu.REFERENCED_TABLE_NAME',
                'kcu.REFERENCED_COLUMN_NAME',
                'rc.DELETE_RULE',
                'rc.UPDATE_RULE',
            ]);

        $actualForeignKeys = [];

        foreach ($rows as $row) {
            $table = $row->TABLE_NAME;
            $name = $row->CONSTRAINT_NAME;

            // Prevent unexpected cross-database relationships.
            if ($row->REFERENCED_TABLE_SCHEMA !== $database) {
                $errors[] = "Unexpected referenced database for {$table}.{$name}: "
                    . $row->REFERENCED_TABLE_SCHEMA;
            }

            $actualForeignKeys[$table][$name]['columns'][] =
                $row->COLUMN_NAME;

            $actualForeignKeys[$table][$name]['referenced_table'] =
                $row->REFERENCED_TABLE_NAME;

            $actualForeignKeys[$table][$name]['referenced_columns'][] =
                $row->REFERENCED_COLUMN_NAME;

            $actualForeignKeys[$table][$name]['on_delete'] =
                $row->DELETE_RULE;

            $actualForeignKeys[$table][$name]['on_update'] =
                $row->UPDATE_RULE;
        }

        foreach (self::APPLICATION_TABLES as $table) {
            $expectedKeys = self::EXPECTED_FOREIGN_KEYS[$table] ?? [];
            $actualKeys = $actualForeignKeys[$table] ?? [];

            $missingKeys = array_diff(
                array_keys($expectedKeys),
                array_keys($actualKeys)
            );

            $unexpectedKeys = array_diff(
                array_keys($actualKeys),
                array_keys($expectedKeys)
            );

            if (!empty($missingKeys)) {
                $errors[] = "Missing foreign keys in {$table}: "
                    . implode(', ', $missingKeys);
            }

            if (!empty($unexpectedKeys)) {
                $errors[] = "Unexpected foreign keys in {$table}: "
                    . implode(', ', $unexpectedKeys);
            }

            foreach ($expectedKeys as $name => $expected) {
                if (!isset($actualKeys[$name])) {
                    continue;
                }

                $actual = $actualKeys[$name];

                foreach ($expected as $property => $expectedValue) {
                    $actualValue = $actual[$property];

                    // InnoDB treats NO ACTION and RESTRICT equivalently.
                    if (in_array($property, ['on_delete', 'on_update'], true)) {
                        if ($expectedValue === 'NO ACTION') {
                            $expectedValue = 'RESTRICT';
                        }

                        if ($actualValue === 'NO ACTION') {
                            $actualValue = 'RESTRICT';
                        }
                    }

                    if ($actualValue !== $expectedValue) {
                        $errors[] = "Foreign key mismatch for {$table}.{$name} "
                            . "({$property}): "
                            . 'expected ' . var_export($expectedValue, true)
                            . ', found ' . var_export($actualValue, true);
                    }
                }
            }
        }

        if (!empty($errors)) {
            throw new RuntimeException(
                'Equipment Rental foreign key validation failed:'
                . PHP_EOL
                . implode(PHP_EOL, $errors)
            );
        }
    }

    /**
     * Verify database CHECK constraints and enforcement status.
     */
    private function validateCheckConstraints(): void
    {
        $errors = [];
        $database = DB::connection()->getDatabaseName();

        $rows = DB::table('information_schema.TABLE_CONSTRAINTS as tc')
            ->join(
                'information_schema.CHECK_CONSTRAINTS as cc',
                function ($join) {
                    $join->on('tc.CONSTRAINT_SCHEMA', '=', 'cc.CONSTRAINT_SCHEMA')
                        ->on('tc.CONSTRAINT_NAME', '=', 'cc.CONSTRAINT_NAME');
                }
            )
            ->where('tc.TABLE_SCHEMA', $database)
            ->where('tc.CONSTRAINT_TYPE', 'CHECK')
            ->whereIn('tc.TABLE_NAME', self::APPLICATION_TABLES)
            ->get([
                'tc.TABLE_NAME',
                'tc.CONSTRAINT_NAME',
                'tc.ENFORCED',
                'cc.CHECK_CLAUSE',
            ]);

        $actualConstraints = [];

        foreach ($rows as $row) {
            $actualConstraints[$row->TABLE_NAME][$row->CONSTRAINT_NAME] = [
                'expression' => $row->CHECK_CLAUSE,
                'enforced' => $row->ENFORCED,
            ];
        }

        foreach (self::APPLICATION_TABLES as $table) {
            $expectedChecks = self::EXPECTED_CHECK_CONSTRAINTS[$table] ?? [];
            $actualChecks = $actualConstraints[$table] ?? [];

            $missingChecks = array_diff(
                array_keys($expectedChecks),
                array_keys($actualChecks)
            );

            $unexpectedChecks = array_diff(
                array_keys($actualChecks),
                array_keys($expectedChecks)
            );

            if (!empty($missingChecks)) {
                $errors[] = "Missing CHECK constraints in {$table}: "
                    . implode(', ', $missingChecks);
            }

            if (!empty($unexpectedChecks)) {
                $errors[] = "Unexpected CHECK constraints in {$table}: "
                    . implode(', ', $unexpectedChecks);
            }

            foreach ($expectedChecks as $name => $expected) {
                if (!isset($actualChecks[$name])) {
                    continue;
                }

                $actual = $actualChecks[$name];

                if ($actual['enforced'] !== $expected['enforced']) {
                    $errors[] = "CHECK enforcement mismatch for {$table}.{$name}: "
                        . "expected {$expected['enforced']}, "
                        . "found {$actual['enforced']}";
                }

                $expectedExpression = $this->normalizeCheckExpression(
                    $expected['expression']
                );

                $actualExpression = $this->normalizeCheckExpression(
                    $actual['expression']
                );

                if ($actualExpression !== $expectedExpression) {
                    $errors[] = "CHECK expression mismatch for {$table}.{$name}: "
                        . "expected {$expected['expression']}, "
                        . "found {$actual['expression']}";
                }
            }
        }

        if (!empty($errors)) {
            throw new RuntimeException(
                'Equipment Rental CHECK constraint validation failed:'
                . PHP_EOL
                . implode(PHP_EOL, $errors)
            );
        }
    }

    /**
     * Normalize known MySQL formatting variations in baseline
     * loan date CHECK expressions.
     */
    private function normalizeCheckExpression(string $expression): string
    {
        $expression = strtolower(trim($expression));
        $expression = str_replace('`', '', $expression);
        $expression = preg_replace('/\s+/', ' ', $expression);

        // Normalize comparison operator spacing.
        $expression = preg_replace('/\s*>=\s*/', ' >= ', $expression);

        // Normalize equivalent calendar date conversions.
        $expression = preg_replace(
            '/cast\(\s*checkout_date\s+as\s+date\s*\)/',
            'date(checkout_date)',
            $expression
        );

        // Remove redundant parentheses around known predicates.
        $predicates = [
            'due_date >= date(checkout_date)',
            'return_date is null',
            'return_date >= checkout_date',
            'return_date is null or return_date >= checkout_date',
        ];

        foreach ($predicates as $predicate) {
            $expression = str_replace(
                '(' . $predicate . ')',
                $predicate,
                $expression
            );
        }

        return $expression;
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