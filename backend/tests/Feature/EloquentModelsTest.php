<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EloquentModelsTest extends TestCase
{
    /**
     * Prepare a clean, isolated MySQL database before each test.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertIsolatedTestDatabase();

        $this->resetTestDatabase();

        $this->artisan('migrate', [
            '--force' => true,
        ])->assertSuccessful();
    }

    /**
     * Remove known application tables in dependency order.
     */
    private function resetTestDatabase(): void
    {
        // Reconfirm isolation immediately before destructive operations.
        $this->assertIsolatedTestDatabase();

        $tables = [
            'loans',
            'equipment',
            'users',
            'schema_migrations',
            'app_setup',
            'migrations',
        ];

        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }
    }

    /**
     * Verify the isolated database contains the required model tables.
     */
    public function test_eloquent_database_is_prepared(): void
    {
        $this->assertIsolatedTestDatabase();

        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('equipment'));
        $this->assertTrue(Schema::hasTable('loans'));
    }

    /**
     * Verify model mappings match the existing database schema.
     */
    public function test_models_use_expected_database_configuration(): void
    {
        $models = [
            [new User(), 'users'],
            [new Equipment(), 'equipment'],
            [new Loan(), 'loans'],
        ];

        foreach ($models as [$model, $table]) {
            $this->assertSame($table, $model->getTable());
            $this->assertSame('id', $model->getKeyName());
            $this->assertSame('int', $model->getKeyType());
            $this->assertTrue($model->getIncrementing());
            $this->assertFalse($model->usesTimestamps());
        }
    }

    /**
     * Verify user creation, retrieval, updating, and deletion.
     */
    public function test_user_supports_crud_operations(): void
    {
        $user = User::factory()->create([
            'name' => 'Test Borrower',
            'email' => 'borrower@example.com',
        ]);

        $this->assertTrue($user->exists);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Test Borrower',
            'email' => 'borrower@example.com',
            'role' => 'borrower',
            'is_active' => true,
        ]);

        $retrieved = User::findOrFail($user->id);

        $this->assertSame($user->id, $retrieved->id);
        $this->assertSame('Test Borrower', $retrieved->name);
        $this->assertSame('borrower@example.com', $retrieved->email);

        $retrieved->update([
            'name' => 'Updated Borrower',
            'email' => 'updated@example.com',
        ]);

        $retrieved->refresh();

        $this->assertSame('Updated Borrower', $retrieved->name);
        $this->assertSame('updated@example.com', $retrieved->email);

        $retrieved->delete();

        $this->assertDatabaseMissing('users', [
            'id' => $user->id,
        ]);
    }

    /**
     * Verify passwords are hashed and use the existing authentication column.
     */
    public function test_user_password_hashing_and_authentication_mapping(): void
    {
        $user = User::factory()->create();

        $user->password_hash = 'TestPassword123!';
        $user->save();
        $user->refresh();

        $this->assertNotSame('TestPassword123!', $user->password_hash);

        $this->assertTrue(
            Hash::check('TestPassword123!', $user->password_hash)
        );

        $this->assertSame('password_hash', $user->getAuthPasswordName());
        $this->assertSame($user->password_hash, $user->getAuthPassword());
        $this->assertNull($user->getRememberTokenName());
    }

    /**
     * Verify sensitive password hashes are excluded from serialization.
     */
    public function test_user_password_hash_is_hidden_from_serialization(): void
    {
        $user = User::factory()->create()->refresh();

        $array = $user->toArray();
        $json = $user->toJson();

        $this->assertArrayHasKey('name', $array);
        $this->assertArrayHasKey('email', $array);
        $this->assertArrayNotHasKey('password_hash', $array);

        $this->assertStringNotContainsString('password_hash', $json);
        $this->assertStringNotContainsString($user->password_hash, $json);
    }

    /**
     * Verify protected attributes cannot be changed through mass assignment.
     */
    public function test_user_mass_assignment_protection(): void
    {
        $user = User::factory()->create()->refresh();

        $originalId = $user->id;
        $originalPassword = $user->password_hash;
        $originalCreatedAt = $user->created_at->toDateTimeString();

        $user->fill([
            'id' => 999999,
            'name' => 'Updated Name',
            'email' => 'protected@example.com',
            'password_hash' => 'UnauthorizedPassword',
            'role' => 'department_lead',
            'is_active' => false,
            'created_at' => '2000-01-01 00:00:00',
            'updated_at' => '2000-01-01 00:00:00',
        ]);

        $user->save();
        $user->refresh();

        $this->assertSame($originalId, $user->id);
        $this->assertSame('Updated Name', $user->name);
        $this->assertSame('protected@example.com', $user->email);
        $this->assertSame($originalPassword, $user->password_hash);
        $this->assertSame('borrower', $user->role);
        $this->assertTrue($user->is_active);

        $this->assertSame(
            $originalCreatedAt,
            $user->created_at->toDateTimeString()
        );

        $this->assertNotSame(
            '2000-01-01 00:00:00',
            $user->updated_at->toDateTimeString()
        );
    }

    /**
     * Verify boolean and timestamp attribute casting.
     */
    public function test_user_attribute_casting(): void
    {
        $user = User::factory()->create()->refresh();

        $this->assertIsBool($user->is_active);
        $this->assertTrue($user->is_active);

        $this->assertInstanceOf(Carbon::class, $user->created_at);
        $this->assertInstanceOf(Carbon::class, $user->updated_at);

        $user->is_active = false;
        $user->save();
        $user->refresh();

        $this->assertIsBool($user->is_active);
        $this->assertFalse($user->is_active);
    }

    /**
     * Verify equipment creation, retrieval, updating, and deletion.
     */
    public function test_equipment_supports_crud_operations(): void
    {
        $equipment = Equipment::factory()->create([
            'name' => 'Dell Laptop',
            'asset_tag' => 'EQ-1001',
            'description' => 'Development laptop',
            'location' => 'Room 101',
        ]);

        $this->assertTrue($equipment->exists);

        $this->assertDatabaseHas('equipment', [
            'id' => $equipment->id,
            'name' => 'Dell Laptop',
            'asset_tag' => 'EQ-1001',
            'location' => 'Room 101',
        ]);

        $retrieved = Equipment::findOrFail($equipment->id);

        $this->assertSame($equipment->id, $retrieved->id);
        $this->assertSame('Dell Laptop', $retrieved->name);
        $this->assertSame('EQ-1001', $retrieved->asset_tag);
        $this->assertSame('Development laptop', $retrieved->description);

        $retrieved->update([
            'name' => 'Updated Laptop',
            'location' => 'Room 202',
            'equipment_condition' => 'fair',
        ]);

        $retrieved->refresh();

        $this->assertSame('Updated Laptop', $retrieved->name);
        $this->assertSame('Room 202', $retrieved->location);
        $this->assertSame('fair', $retrieved->equipment_condition);

        $retrieved->delete();

        $this->assertDatabaseMissing('equipment', [
            'id' => $equipment->id,
        ]);
    }

    /**
     * Verify database defaults and nullable equipment attributes.
     */
    public function test_equipment_uses_database_defaults(): void
    {
        $equipment = Equipment::create([
            'name' => 'Test Projector',
            'asset_tag' => 'EQ-2001',
        ]);

        $equipment->refresh();

        $this->assertSame('available', $equipment->status);
        $this->assertSame('good', $equipment->equipment_condition);
        $this->assertNull($equipment->description);
        $this->assertNull($equipment->location);
        $this->assertNotNull($equipment->created_at);
        $this->assertNotNull($equipment->updated_at);
    }

    /**
     * Verify protected equipment attributes cannot be mass assigned.
     */
    public function test_equipment_mass_assignment_protection(): void
    {
        $equipment = Equipment::factory()->create()->refresh();

        $originalId = $equipment->id;
        $originalCreatedAt = $equipment->created_at->toDateTimeString();

        $equipment->fill([
            'id' => 999999,
            'name' => 'Updated Camera',
            'asset_tag' => 'EQ-3001',
            'description' => 'Updated description',
            'location' => 'Room 303',
            'equipment_condition' => 'excellent',
            'status' => 'retired',
            'created_at' => '2000-01-01 00:00:00',
            'updated_at' => '2000-01-01 00:00:00',
        ]);

        $equipment->save();
        $equipment->refresh();

        $this->assertSame($originalId, $equipment->id);
        $this->assertSame('Updated Camera', $equipment->name);
        $this->assertSame('EQ-3001', $equipment->asset_tag);
        $this->assertSame('Updated description', $equipment->description);
        $this->assertSame('Room 303', $equipment->location);
        $this->assertSame('excellent', $equipment->equipment_condition);
        $this->assertSame('available', $equipment->status);

        $this->assertSame(
            $originalCreatedAt,
            $equipment->created_at->toDateTimeString()
        );

        $this->assertNotSame(
            '2000-01-01 00:00:00',
            $equipment->updated_at->toDateTimeString()
        );
    }

    /**
     * Verify timestamp casting and explicit inventory status updates.
     */
    public function test_equipment_attribute_casting_and_status_updates(): void
    {
        $equipment = Equipment::factory()->create()->refresh();

        $this->assertInstanceOf(Carbon::class, $equipment->created_at);
        $this->assertInstanceOf(Carbon::class, $equipment->updated_at);

        $equipment->status = 'maintenance';
        $equipment->save();
        $equipment->refresh();

        $this->assertSame('maintenance', $equipment->status);

        $equipment->status = 'available';
        $equipment->save();
        $equipment->refresh();

        $this->assertSame('available', $equipment->status);
    }

    /**
     * Verify MySQL rejects duplicate equipment asset tags.
     */
    public function test_equipment_rejects_duplicate_asset_tags(): void
    {
        Equipment::factory()->create([
            'asset_tag' => 'EQ-4001',
        ]);

        try {
            Equipment::factory()->create([
                'asset_tag' => 'EQ-4001',
            ]);

            $this->fail('Duplicate equipment asset tag was accepted.');
        } catch (QueryException $exception) {
            $this->assertSame('23000', $exception->errorInfo[0]);
            $this->assertSame(1062, $exception->errorInfo[1]);
        }

        $this->assertSame(
            1,
            Equipment::where('asset_tag', 'EQ-4001')->count()
        );
    }

    /**
     * Verify loan creation, retrieval, updating, and deletion.
     */
    public function test_loan_supports_crud_operations(): void
    {
        $loan = Loan::factory()->create()->refresh();

        $this->assertTrue($loan->exists);

        $this->assertDatabaseHas('loans', [
            'id' => $loan->id,
            'borrower_id' => $loan->borrower_id,
            'equipment_id' => $loan->equipment_id,
        ]);

        $retrieved = Loan::findOrFail($loan->id);

        $this->assertSame($loan->id, $retrieved->id);
        $this->assertSame($loan->borrower_id, $retrieved->borrower_id);
        $this->assertSame($loan->equipment_id, $retrieved->equipment_id);

        $newDueDate = $retrieved->due_date
            ->copy()
            ->addDays(3)
            ->toDateString();

        $retrieved->update([
            'due_date' => $newDueDate,
        ]);

        $retrieved->refresh();

        $this->assertSame(
            $newDueDate,
            $retrieved->due_date->toDateString()
        );

        $retrieved->delete();

        $this->assertDatabaseMissing('loans', [
            'id' => $loan->id,
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $loan->borrower_id,
        ]);

        $this->assertDatabaseHas('equipment', [
            'id' => $loan->equipment_id,
        ]);
    }

    /**
     * Verify loan attribute casting and nullable return fields.
     */
    public function test_loan_attribute_casting(): void
    {
        $loan = Loan::factory()->create()->refresh();

        $this->assertIsInt($loan->borrower_id);
        $this->assertIsInt($loan->equipment_id);
        $this->assertIsInt($loan->active_equipment_id);

        $this->assertInstanceOf(Carbon::class, $loan->checkout_date);
        $this->assertInstanceOf(Carbon::class, $loan->due_date);
        $this->assertInstanceOf(Carbon::class, $loan->created_at);
        $this->assertInstanceOf(Carbon::class, $loan->updated_at);

        $this->assertNull($loan->return_date);
        $this->assertNull($loan->return_condition);
        $this->assertNull($loan->return_condition_notes);

        $loan->return_date = $loan->checkout_date->copy()->addDay();
        $loan->save();
        $loan->refresh();

        $this->assertInstanceOf(Carbon::class, $loan->return_date);
        $this->assertNull($loan->active_equipment_id);
    }

    /**
     * Verify due dates retain date-only values during serialization.
     */
    public function test_loan_due_date_preserves_date_only_serialization(): void
    {
        $loan = Loan::factory()->create([
            'checkout_date' => '2026-12-01 14:30:00',
            'due_date' => '2026-12-08',
        ])->refresh();

        $this->assertSame(
            '2026-12-08',
            $loan->due_date->toDateString()
        );

        $this->assertSame(
            '2026-12-08',
            $loan->toArray()['due_date']
        );

        $json = json_decode(
            $loan->toJson(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $this->assertSame('2026-12-08', $json['due_date']);

        $this->assertSame(
            '2026-12-01 14:30:00',
            $loan->checkout_date->toDateTimeString()
        );

        $this->assertNull($json['return_date']);
    }

    /**
     * Verify protected loan attributes cannot be mass assigned.
     */
    public function test_loan_mass_assignment_protection(): void
    {
        $loan = Loan::factory()->create()->refresh();

        $originalId = $loan->id;
        $originalBorrowerId = $loan->borrower_id;
        $originalEquipmentId = $loan->equipment_id;
        $originalCheckout = $loan->checkout_date->toDateTimeString();
        $originalCreatedAt = $loan->created_at->toDateTimeString();

        $newDueDate = $loan->due_date
            ->copy()
            ->addDays(5)
            ->toDateString();

        $loan->fill([
            'id' => 999999,
            'borrower_id' => 999999,
            'equipment_id' => 999999,
            'checkout_date' => '2000-01-01 00:00:00',
            'due_date' => $newDueDate,
            'return_date' => '2099-01-01 00:00:00',
            'return_condition' => 'good',
            'return_condition_notes' => 'Test condition notes',
            'active_equipment_id' => 999999,
            'created_at' => '2000-01-01 00:00:00',
            'updated_at' => '2000-01-01 00:00:00',
        ]);

        $loan->save();
        $loan->refresh();

        $this->assertSame($originalId, $loan->id);
        $this->assertSame($originalBorrowerId, $loan->borrower_id);
        $this->assertSame($originalEquipmentId, $loan->equipment_id);
        $this->assertSame($originalEquipmentId, $loan->active_equipment_id);

        $this->assertSame(
            $originalCheckout,
            $loan->checkout_date->toDateTimeString()
        );

        $this->assertSame($newDueDate, $loan->due_date->toDateString());
        $this->assertNull($loan->return_date);
        $this->assertSame('good', $loan->return_condition);

        $this->assertSame(
            'Test condition notes',
            $loan->return_condition_notes
        );

        $this->assertSame(
            $originalCreatedAt,
            $loan->created_at->toDateTimeString()
        );

        $this->assertNotSame(
            '2000-01-01 00:00:00',
            $loan->updated_at->toDateTimeString()
        );
    }

    /**
     * Verify generated equipment tracking throughout the loan lifecycle.
     */
    public function test_loan_generated_column_tracks_active_loans(): void
    {
        $loan = Loan::factory()->create()->refresh();

        $this->assertSame(
            $loan->equipment_id,
            $loan->active_equipment_id
        );

        $this->assertNull($loan->return_date);

        $loan->return_date = $loan->checkout_date->copy()->addHour();
        $loan->return_condition = 'good';
        $loan->return_condition_notes = 'Returned without damage.';
        $loan->save();
        $loan->refresh();

        $this->assertNull($loan->active_equipment_id);
        $this->assertNotNull($loan->return_date);
        $this->assertSame('good', $loan->return_condition);

        $this->assertSame(
            'Returned without damage.',
            $loan->return_condition_notes
        );

        $nextCheckout = $loan->return_date->copy()->addHour();

        $newLoan = Loan::factory()->create([
            'equipment_id' => $loan->equipment_id,
            'checkout_date' => $nextCheckout,
            'due_date' => $nextCheckout->copy()->addDays(7)->toDateString(),
        ])->refresh();

        $this->assertNotSame($loan->id, $newLoan->id);

        $this->assertSame(
            $loan->equipment_id,
            $newLoan->active_equipment_id
        );

        $this->assertSame(
            2,
            Loan::where('equipment_id', $loan->equipment_id)->count()
        );
    }

    /**
     * Verify MySQL rejects multiple active loans for the same equipment.
     */
    public function test_loan_rejects_duplicate_active_equipment_checkout(): void
    {
        $loan = Loan::factory()->create()->refresh();

        $secondBorrower = User::factory()->create();

        try {
            Loan::factory()->create([
                'borrower_id' => $secondBorrower->id,
                'equipment_id' => $loan->equipment_id,
            ]);

            $this->fail('Duplicate active equipment checkout was accepted.');
        } catch (QueryException $exception) {
            $this->assertSame('23000', $exception->errorInfo[0]);
            $this->assertSame(1062, $exception->errorInfo[1]);

            $this->assertStringContainsString(
                'uq_loans_active_equipment',
                $exception->getMessage()
            );
        }

        $this->assertSame(
            1,
            Loan::where('equipment_id', $loan->equipment_id)
                ->whereNull('return_date')
                ->count()
        );
    }

    /**
     * Verify borrowers retrieve only their own loans.
     */
    public function test_user_retrieves_only_associated_loans(): void
    {
        $borrower = User::factory()->create();
        $otherBorrower = User::factory()->create();

        $firstLoan = Loan::factory()->create([
            'borrower_id' => $borrower->id,
        ]);

        $secondLoan = Loan::factory()->create([
            'borrower_id' => $borrower->id,
        ]);

        $unrelatedLoan = Loan::factory()->create([
            'borrower_id' => $otherBorrower->id,
        ]);

        $loans = $borrower->loans;

        $this->assertCount(2, $loans);
        $this->assertTrue($loans->contains($firstLoan));
        $this->assertTrue($loans->contains($secondLoan));
        $this->assertFalse($loans->contains($unrelatedLoan));

        foreach ($loans as $loan) {
            $this->assertInstanceOf(Loan::class, $loan);
            $this->assertSame($borrower->id, $loan->borrower_id);
        }

        $this->assertCount(1, $otherBorrower->loans);
    }

    /**
     * Verify equipment retrieves its complete loan history.
     */
    public function test_equipment_retrieves_complete_loan_history(): void
    {
        $equipment = Equipment::factory()->create([
            'status' => 'checked_out',
        ]);

        $returnedLoan = Loan::factory()->create([
            'equipment_id' => $equipment->id,
            'checkout_date' => '2026-12-01 09:00:00',
            'due_date' => '2026-12-08',
            'return_date' => '2026-12-05 14:00:00',
            'return_condition' => 'good',
        ]);

        $activeLoan = Loan::factory()->create([
            'equipment_id' => $equipment->id,
            'checkout_date' => '2026-12-10 09:00:00',
            'due_date' => '2026-12-17',
        ]);

        $unrelatedLoan = Loan::factory()->create();

        $history = $equipment->loans;

        $this->assertCount(2, $history);
        $this->assertTrue($history->contains($returnedLoan));
        $this->assertTrue($history->contains($activeLoan));
        $this->assertFalse($history->contains($unrelatedLoan));

        foreach ($history as $loan) {
            $this->assertInstanceOf(Loan::class, $loan);
            $this->assertSame($equipment->id, $loan->equipment_id);
        }

        $this->assertCount(1, $history->whereNull('return_date'));
        $this->assertCount(1, $history->whereNotNull('return_date'));
    }

    /**
     * Verify each loan belongs to the correct borrower.
     */
    public function test_loan_retrieves_correct_borrower(): void
    {
        $unrelatedUser = User::factory()->create();

        $borrower = User::factory()->create([
            'name' => 'Assigned Borrower',
            'email' => 'assigned@example.com',
        ]);

        $loan = Loan::factory()->create([
            'borrower_id' => $borrower->id,
        ]);

        $associatedBorrower = $loan->borrower;

        $this->assertInstanceOf(User::class, $associatedBorrower);
        $this->assertTrue($associatedBorrower->is($borrower));
        $this->assertFalse($associatedBorrower->is($unrelatedUser));

        $this->assertSame(
            $loan->borrower_id,
            $associatedBorrower->id
        );

        $this->assertSame('Assigned Borrower', $associatedBorrower->name);
        $this->assertSame('assigned@example.com', $associatedBorrower->email);
    }

    /**
     * Verify each loan belongs to the correct equipment item.
     */
    public function test_loan_retrieves_correct_equipment(): void
    {
        $unrelatedEquipment = Equipment::factory()->create();

        $equipment = Equipment::factory()->create([
            'name' => 'Assigned Laptop',
            'asset_tag' => 'EQ-5001',
            'status' => 'checked_out',
        ]);

        $loan = Loan::factory()->create([
            'equipment_id' => $equipment->id,
        ]);

        $associatedEquipment = $loan->equipment;

        $this->assertInstanceOf(Equipment::class, $associatedEquipment);
        $this->assertTrue($associatedEquipment->is($equipment));
        $this->assertFalse($associatedEquipment->is($unrelatedEquipment));

        $this->assertSame(
            $loan->equipment_id,
            $associatedEquipment->id
        );

        $this->assertSame('Assigned Laptop', $associatedEquipment->name);
        $this->assertSame('EQ-5001', $associatedEquipment->asset_tag);
        $this->assertSame('checked_out', $associatedEquipment->status);
    }

    /**
     * Verify users and equipment without loans return empty collections.
     */
    public function test_models_without_loans_return_empty_collections(): void
    {
        $borrower = User::factory()->create();
        $equipment = Equipment::factory()->create();

        $this->assertTrue($borrower->loans->isEmpty());
        $this->assertTrue($equipment->loans->isEmpty());

        $this->assertCount(0, $borrower->loans);
        $this->assertCount(0, $equipment->loans);

        $this->assertSame(0, $borrower->loans()->count());
        $this->assertSame(0, $equipment->loans()->count());
    }

    /**
     * Verify eager-loaded relationships resolve correctly
     * without exposing sensitive borrower attributes.
     */
    public function test_loan_relationships_support_eager_loading(): void
    {
        Loan::factory()->count(3)->create();

        $loans = Loan::with(['borrower', 'equipment'])->get();

        $this->assertCount(3, $loans);

        foreach ($loans as $loan) {
            $this->assertTrue($loan->relationLoaded('borrower'));
            $this->assertTrue($loan->relationLoaded('equipment'));

            $this->assertInstanceOf(User::class, $loan->borrower);
            $this->assertInstanceOf(Equipment::class, $loan->equipment);

            $this->assertSame(
                $loan->borrower_id,
                $loan->borrower->id
            );

            $this->assertSame(
                $loan->equipment_id,
                $loan->equipment->id
            );

            $serialized = $loan->toArray();

            $this->assertArrayHasKey('borrower', $serialized);
            $this->assertArrayHasKey('equipment', $serialized);

            $this->assertArrayNotHasKey(
                'password_hash',
                $serialized['borrower']
            );

            $this->assertStringNotContainsString(
                'password_hash',
                $loan->toJson()
            );
        }
    }

    /**
     * Verify borrowers with historical loans cannot be deleted.
     */
    public function test_borrower_with_loan_history_cannot_be_deleted(): void
    {
        $borrower = User::factory()->create();

        $loan = Loan::factory()->create([
            'borrower_id' => $borrower->id,
            'checkout_date' => '2026-12-01 09:00:00',
            'due_date' => '2026-12-08',
            'return_date' => '2026-12-05 14:00:00',
            'return_condition' => 'good',
        ]);

        try {
            $borrower->delete();

            $this->fail('Borrower with loan history was deleted.');
        } catch (QueryException $exception) {
            $this->assertSame('23000', $exception->errorInfo[0]);
            $this->assertSame(1451, $exception->errorInfo[1]);

            $this->assertStringContainsString(
                'fk_loans_borrower',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseHas('users', [
            'id' => $borrower->id,
        ]);

        $this->assertDatabaseHas('loans', [
            'id' => $loan->id,
            'borrower_id' => $borrower->id,
        ]);
    }

    /**
     * Verify equipment with historical loans cannot be deleted.
     */
    public function test_equipment_with_loan_history_cannot_be_deleted(): void
    {
        $equipment = Equipment::factory()->create();

        $loan = Loan::factory()->create([
            'equipment_id' => $equipment->id,
            'checkout_date' => '2026-12-01 09:00:00',
            'due_date' => '2026-12-08',
            'return_date' => '2026-12-05 14:00:00',
            'return_condition' => 'good',
        ]);

        try {
            $equipment->delete();

            $this->fail('Equipment with loan history was deleted.');
        } catch (QueryException $exception) {
            $this->assertSame('23000', $exception->errorInfo[0]);
            $this->assertSame(1451, $exception->errorInfo[1]);

            $this->assertStringContainsString(
                'fk_loans_equipment',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseHas('equipment', [
            'id' => $equipment->id,
        ]);

        $this->assertDatabaseHas('loans', [
            'id' => $loan->id,
            'equipment_id' => $equipment->id,
        ]);
    }

    /**
     * Verify loans cannot reference nonexistent borrowers.
     */
    public function test_loan_rejects_nonexistent_borrower(): void
    {
        $equipment = Equipment::factory()->create();

        try {
            Loan::factory()->create([
                'borrower_id' => 999999,
                'equipment_id' => $equipment->id,
            ]);

            $this->fail('Loan accepted a nonexistent borrower.');
        } catch (QueryException $exception) {
            $this->assertSame('23000', $exception->errorInfo[0]);
            $this->assertSame(1452, $exception->errorInfo[1]);

            $this->assertStringContainsString(
                'fk_loans_borrower',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseCount('loans', 0);

        $this->assertDatabaseHas('equipment', [
            'id' => $equipment->id,
        ]);
    }

    /**
     * Verify loans cannot reference nonexistent equipment.
     */
    public function test_loan_rejects_nonexistent_equipment(): void
    {
        $borrower = User::factory()->create();

        try {
            Loan::factory()->create([
                'borrower_id' => $borrower->id,
                'equipment_id' => 999999,
            ]);

            $this->fail('Loan accepted nonexistent equipment.');
        } catch (QueryException $exception) {
            $this->assertSame('23000', $exception->errorInfo[0]);
            $this->assertSame(1452, $exception->errorInfo[1]);

            $this->assertStringContainsString(
                'fk_loans_equipment',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseCount('loans', 0);

        $this->assertDatabaseHas('users', [
            'id' => $borrower->id,
        ]);
    }

    /**
     * Verify due dates cannot precede checkout dates.
     */
    public function test_loan_rejects_due_date_before_checkout(): void
    {
        $loan = Loan::factory()->create([
            'checkout_date' => '2026-12-10 09:00:00',
            'due_date' => '2026-12-17',
        ]);

        try {
            $loan->update([
                'due_date' => '2026-12-09',
            ]);

            $this->fail('Due date before checkout was accepted.');
        } catch (QueryException $exception) {
            $this->assertSame(3819, $exception->errorInfo[1]);

            $this->assertStringContainsString(
                'chk_loans_due_date',
                $exception->getMessage()
            );
        }

        $loan->refresh();

        $this->assertSame(
            '2026-12-17',
            $loan->due_date->toDateString()
        );

        $this->assertNull($loan->return_date);

        $this->assertSame(
            $loan->equipment_id,
            $loan->active_equipment_id
        );
    }

    /**
     * Verify return timestamps cannot precede checkout timestamps.
     */
    public function test_loan_rejects_return_date_before_checkout(): void
    {
        $loan = Loan::factory()->create([
            'checkout_date' => '2026-12-10 09:00:00',
            'due_date' => '2026-12-17',
        ]);

        try {
            $loan->return_date = '2026-12-10 08:59:59';
            $loan->save();

            $this->fail('Return timestamp before checkout was accepted.');
        } catch (QueryException $exception) {
            $this->assertSame(3819, $exception->errorInfo[1]);

            $this->assertStringContainsString(
                'chk_loans_return_date',
                $exception->getMessage()
            );
        }

        $loan->refresh();

        $this->assertNull($loan->return_date);

        $this->assertSame(
            $loan->equipment_id,
            $loan->active_equipment_id
        );

        $this->assertSame(
            '2026-12-10 09:00:00',
            $loan->checkout_date->toDateTimeString()
        );
    }
}
