<?php

namespace Tests\Bridge;

use App\Models\User;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

class LoanBridgeIntegrationTest extends BridgeTestCase
{
    private array $createdUserIds = [];
    private array $createdEquipmentIds = [];

    private User $staff;
    private User $borrower;
    private int $equipmentId;
    private string $dueDate;

    protected function setUp(): void
    {
        parent::setUp();

        $this->staff = $this->createUser('lab_staff');
        $this->borrower = $this->createUser('borrower');
        $this->equipmentId = $this->createEquipment();

        $this->dueDate = DB::selectOne(
            'SELECT DATE_ADD(CURDATE(), INTERVAL 14 DAY) AS due_date'
        )->due_date;

        $this->actingAs($this->staff, 'web');
    }

    protected function tearDown(): void
    {
        try {
            $this->assertIsolatedBridgeDatabase();

            if ($this->createdEquipmentIds !== []) {
                DB::table('loans')
                    ->whereIn('equipment_id', $this->createdEquipmentIds)
                    ->delete();

                DB::table('equipment')
                    ->whereIn('id', $this->createdEquipmentIds)
                    ->delete();
            }

            if ($this->createdUserIds !== []) {
                DB::table('users')
                    ->whereIn('id', $this->createdUserIds)
                    ->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    private function createUser(string $role): User
    {
        $user = User::factory()->create([
            'role' => $role,
            'is_active' => true,
        ]);

        $this->createdUserIds[] = $user->id;

        return $user;
    }

    private function createEquipment(): int
    {
        $id = DB::table('equipment')->insertGetId([
            'name' => 'Bridge Camera '.bin2hex(random_bytes(6)),
            'asset_tag' => 'BRIDGE-'.bin2hex(random_bytes(12)),
            'status' => 'available',
            'equipment_condition' => 'good',
        ]);

        $this->createdEquipmentIds[] = $id;

        return $id;
    }

    private function checkoutPayload(): array
    {
        return [
            'equipment_id' => $this->equipmentId,
            'borrower_id' => $this->borrower->id,
            'due_date' => $this->dueDate,
        ];
    }

    private function checkoutEquipment(): int
    {
        $response = $this->postJson(
            '/api/loans/checkout',
            $this->checkoutPayload()
        );

        $response->assertOk();

        $response->assertExactJson([
            'message' => 'Equipment checked out successfully!',
        ]);

        $loanId = DB::table('loans')
            ->where('equipment_id', $this->equipmentId)
            ->whereNull('return_date')
            ->value('id');

        $this->assertNotNull($loanId);

        return (int) $loanId;
    }

    private function getResource(string $target)
    {
        return $this->call(
            'GET',
            $target,
            [],
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
            ''
        );
    }

    /**
     * Verify native Laravel inventory reflects equipment changes
     * from native checkout and returns.
     */
    private function assertInventoryStatus(string $expectedStatus): void
    {
        $bridgeEnabled = config('auth_bridge.enabled');

        try {
            // Inventory retrieval must succeed independently of Express.
            config(['auth_bridge.enabled' => false]);

            $response = $this->getResource('/api/equipment');

            $response->assertOk();

            $inventory = collect($response->json());

            $matches = $inventory->whereStrict('id', $this->equipmentId);

            $this->assertCount(1, $matches);

            $item = $matches->first();

            $this->assertSame(
                $expectedStatus,
                $item['status']
            );
        } finally {
            // Restore forwarding for subsequent reads and returns.
            config(['auth_bridge.enabled' => $bridgeEnabled]);
        }
    }

    public function test_checkout_options_include_eligible_records(): void
    {
        $response = $this->getResource('/api/loans/checkout-options');

        $response->assertOk();

        $response->assertJsonStructure([
            'equipment',
            'borrowers',
            'today',
            'default_due_date',
        ]);

        $this->assertContains(
            $this->equipmentId,
            array_column($response->json('equipment'), 'id')
        );

        $this->assertContains(
            $this->borrower->id,
            array_column($response->json('borrowers'), 'id')
        );

        $this->assertNotContains(
            $this->staff->id,
            array_column($response->json('borrowers'), 'id')
        );

        $this->assertSame(
            $this->dueDate,
            $response->json('default_due_date')
        );
    }

    public static function staffProvider(): array
    {
        return [
            'Lab Staff' => ['lab_staff'],
            'Department Lead' => ['department_lead'],
        ];
    }

    #[DataProvider('staffProvider')]
    public function test_staff_can_checkout_equipment(string $role): void
    {
        $this->actingAs($this->createUser($role), 'web');

        $loanId = $this->checkoutEquipment();

        $this->assertDatabaseHas('loans', [
            'id' => $loanId,
            'equipment_id' => $this->equipmentId,
            'borrower_id' => $this->borrower->id,
            'due_date' => $this->dueDate,
            'return_date' => null,
            'active_equipment_id' => $this->equipmentId,
        ]);

        $this->assertDatabaseHas('equipment', [
            'id' => $this->equipmentId,
            'status' => 'checked_out',
        ]);

        $this->assertInventoryStatus('checked_out');
    }

    public function test_duplicate_checkout_is_rejected(): void
    {
        $this->checkoutEquipment();

        $response = $this->postJson(
            '/api/loans/checkout',
            $this->checkoutPayload()
        );

        $response->assertStatus(409);

        $response->assertExactJson([
            'error' => 'Equipment is not available.',
        ]);

        $this->assertSame(
            1,
            DB::table('loans')
                ->where('equipment_id', $this->equipmentId)
                ->count()
        );
    }

    public function test_inactive_borrower_cannot_receive_equipment(): void
    {
        DB::table('users')
            ->where('id', $this->borrower->id)
            ->update(['is_active' => 0]);

        $response = $this->postJson(
            '/api/loans/checkout',
            $this->checkoutPayload()
        );

        $response->assertStatus(409);

        $this->assertDatabaseMissing('loans', [
            'equipment_id' => $this->equipmentId,
        ]);

        $this->assertDatabaseHas('equipment', [
            'id' => $this->equipmentId,
            'status' => 'available',
        ]);
    }

    public function test_staff_account_cannot_receive_equipment(): void
    {
        $response = $this->postJson('/api/loans/checkout', [
            ...$this->checkoutPayload(),
            'borrower_id' => $this->staff->id,
        ]);

        $response->assertStatus(409);

        $this->assertDatabaseMissing('loans', [
            'equipment_id' => $this->equipmentId,
        ]);
    }

    public static function invalidDateProvider(): array
    {
        return [
            'empty date' => [''],
            'invalid format' => ['12/31/2030'],
            'invalid calendar date' => ['2030-02-30'],
            'historical date' => ['2000-01-01'],
        ];
    }

    #[DataProvider('invalidDateProvider')]
    public function test_invalid_due_dates_are_rejected(string $date): void
    {
        $response = $this->postJson('/api/loans/checkout', [
            ...$this->checkoutPayload(),
            'due_date' => $date,
        ]);

        $response->assertStatus(400);

        $this->assertDatabaseMissing('loans', [
            'equipment_id' => $this->equipmentId,
        ]);

        $this->assertDatabaseHas('equipment', [
            'id' => $this->equipmentId,
            'status' => 'available',
        ]);
    }

    public static function returnConditionProvider(): array
    {
        return [
            'excellent' => ['excellent', 'available', 'excellent'],
            'good' => ['good', 'available', 'good'],
            'fair' => ['fair', 'available', 'fair'],
            'poor' => ['poor', 'maintenance', 'poor'],
            'damaged' => ['damaged', 'maintenance', 'damaged'],
            'working' => ['working', 'available', 'good'],
            'missing parts' => ['missing_parts', 'maintenance', 'good'],
        ];
    }

    #[DataProvider('returnConditionProvider')]
    public function test_equipment_return_updates_database(
        string $condition,
        string $expectedStatus,
        string $expectedCondition
    ): void {
        $loanId = $this->checkoutEquipment();

        $response = $this->patchJson("/api/loans/{$loanId}/return", [
            'condition' => $condition,
            'conditionNotes' => 'Integration return verification',
        ]);

        $response->assertOk();

        $response->assertExactJson([
            'message' => 'Equipment returned successfully!',
        ]);

        $this->assertDatabaseHas('equipment', [
            'id' => $this->equipmentId,
            'status' => $expectedStatus,
            'equipment_condition' => $expectedCondition,
        ]);

        $this->assertDatabaseHas('loans', [
            'id' => $loanId,
            'return_condition' => $condition,
            'return_condition_notes' => 'Integration return verification',
            'active_equipment_id' => null,
        ]);

        $this->assertNotNull(
            DB::table('loans')
                ->where('id', $loanId)
                ->value('return_date')
        );

        $this->assertInventoryStatus($expectedStatus);
    }

    public function test_duplicate_return_is_rejected(): void
    {
        $loanId = $this->checkoutEquipment();

        $target = "/api/loans/{$loanId}/return";

        $this->patchJson($target, [
            'condition' => 'good',
        ])->assertOk();

        $this->patchJson($target, [
            'condition' => 'damaged',
        ])->assertStatus(404);

        $this->assertDatabaseHas('equipment', [
            'id' => $this->equipmentId,
            'status' => 'available',
            'equipment_condition' => 'good',
        ]);
    }

    public function test_invalid_return_preserves_active_checkout(): void
    {
        $loanId = $this->checkoutEquipment();

        $this->patchJson("/api/loans/{$loanId}/return", [
            'condition' => 'invalid',
        ])->assertStatus(400);

        $this->assertDatabaseHas('loans', [
            'id' => $loanId,
            'return_date' => null,
            'active_equipment_id' => $this->equipmentId,
        ]);

        $this->assertDatabaseHas('equipment', [
            'id' => $this->equipmentId,
            'status' => 'checked_out',
        ]);
    }

    public function test_borrower_cannot_checkout_equipment(): void
    {
        $this->actingAs($this->borrower, 'web');

        $this->postJson(
            '/api/loans/checkout',
            $this->checkoutPayload()
        )->assertForbidden();

        $this->assertDatabaseMissing('loans', [
            'equipment_id' => $this->equipmentId,
        ]);
    }

    public function test_borrower_cannot_return_equipment(): void
    {
        $loanId = $this->checkoutEquipment();

        $this->actingAs($this->borrower, 'web');

        $this->patchJson("/api/loans/{$loanId}/return", [
            'condition' => 'good',
        ])->assertForbidden();

        $this->assertDatabaseHas('loans', [
            'id' => $loanId,
            'return_date' => null,
        ]);
    }

    public function test_active_loans_include_checked_out_equipment(): void
    {
        $loanId = $this->checkoutEquipment();

        $response = $this->getResource('/api/loans/active');

        $response->assertOk();

        $response->assertJsonFragment([
            'id' => $loanId,
            'equipment_id' => $this->equipmentId,
            'borrower_id' => $this->borrower->id,
            'status' => 'active',
        ]);
    }

    public function test_overdue_equipment_is_identified(): void
    {
        $loanId = $this->checkoutEquipment();

        DB::table('loans')
            ->where('id', $loanId)
            ->update([
                'checkout_date' => DB::raw(
                    'DATE_SUB(CURDATE(), INTERVAL 10 DAY)'
                ),
                'due_date' => DB::raw(
                    'DATE_SUB(CURDATE(), INTERVAL 3 DAY)'
                ),
            ]);

        $response = $this->getResource('/api/loans/overdue');

        $response->assertOk();

        $response->assertJsonFragment([
            'id' => $loanId,
            'days_overdue' => 3,
        ]);

        $this->patchJson("/api/loans/{$loanId}/return", [
            'condition' => 'working',
        ])->assertOk();

        $overdue = $this->getResource('/api/loans/overdue')->assertOk();
        $this->assertNotContains($loanId, array_column($overdue->json(), 'id'));
        $this->getResource('/api/loans')->assertOk()->assertJsonFragment([
            'id' => $loanId,
            'status' => 'returned',
        ]);
    }

    public function test_returned_equipment_is_excluded_from_active_loans(): void
    {
        $loanId = $this->checkoutEquipment();

        $this->patchJson("/api/loans/{$loanId}/return", [
            'condition' => 'good',
        ])->assertOk();

        $response = $this->getResource('/api/loans/active');

        $response->assertOk();

        $this->assertNotContains(
            $loanId,
            array_column($response->json(), 'id')
        );
    }

    public function test_returned_loans_remain_in_staff_history(): void
    {
        $loanId = $this->checkoutEquipment();

        $this->patchJson("/api/loans/{$loanId}/return", [
            'condition' => 'good',
        ])->assertOk();

        $response = $this->getResource('/api/loans');

        $response->assertOk();

        $response->assertJsonFragment([
            'id' => $loanId,
            'status' => 'returned',
        ]);
    }

    public function test_native_and_direct_express_history_match_across_a_full_cycle(): void
    {
        // Use a separate Express session against the same disposable records.
        $express = Http::baseUrl('http://app:3000')
            ->acceptJson()
            ->withoutRedirecting()
            ->timeout(10)
            ->withOptions(['cookies' => new CookieJar]);
        $login = $express->post('/login', [
            'email' => $this->staff->email,
            'password' => 'password', // UserFactory's test credential
        ]);
        $this->assertSame(200, $login->status());

        try {
            config(['auth_bridge.enabled' => false]);
            $path = "/equipment/{$this->equipmentId}/history";
            $compare = function (int $count) use ($express, $path): void {
                $legacy = $express->get($path);
                $this->assertSame(200, $legacy->status());
                $this->getResource('/api'.$path)->assertOk()
                    ->assertJsonCount($count)->assertExactJson($legacy->json());
            };

            $compare(0);
            $id = $this->checkoutEquipment();
            $compare(1);
            $this->patchJson("/api/loans/{$id}/return", ['condition' => 'good'])->assertOk();
            $compare(1);
            $this->assertNotSame($id, $this->checkoutEquipment());
            $compare(2);
        } finally {
            $express->post('/logout');
        }
    }

    public function test_equipment_history_preserves_returned_loans(): void
    {
        $loanId = $this->checkoutEquipment();

        $this->patchJson("/api/loans/{$loanId}/return", [
            'condition' => 'excellent',
        ])->assertOk();

        config(['auth_bridge.enabled' => false]);
        Http::preventStrayRequests();
        Http::fake();

        $response = $this->getResource(
            "/api/equipment/{$this->equipmentId}/history"
        );

        $response->assertOk();
        Http::assertNothingSent();

        $response->assertJsonFragment([
            'id' => $loanId,
            'borrower_id' => $this->borrower->id,
            'return_condition' => 'excellent',
            'status' => 'returned',
        ]);
    }

    public function test_staff_can_retrieve_borrower_active_loans(): void
    {
        $loanId = $this->checkoutEquipment();

        $response = $this->getResource(
            "/api/loans/borrower/{$this->borrower->id}"
        );

        $response->assertOk();

        $response->assertJsonFragment([
            'id' => $loanId,
            'equipment_id' => $this->equipmentId,
            'borrower_id' => $this->borrower->id,
        ]);
    }

    public function test_staff_can_retrieve_borrower_loan_history(): void
    {
        $loanId = $this->checkoutEquipment();

        $this->patchJson("/api/loans/{$loanId}/return", [
            'condition' => 'good',
        ])->assertOk();

        $response = $this->getResource(
            "/api/loans/borrower/history/{$this->borrower->id}"
        );

        $response->assertOk();

        $response->assertJsonFragment([
            'id' => $loanId,
            'borrower_id' => $this->borrower->id,
            'return_condition' => 'good',
        ]);
    }

    public function test_borrowers_can_only_view_their_own_loans(): void
    {
        $this->checkoutEquipment();

        $otherBorrower = $this->createUser('borrower');
        $otherEquipment = $this->createEquipment();

        $this->postJson('/api/loans/checkout', [
            'equipment_id' => $otherEquipment,
            'borrower_id' => $otherBorrower->id,
            'due_date' => $this->dueDate,
        ])->assertOk();

        $ownName = DB::table('equipment')
            ->where('id', $this->equipmentId)
            ->value('name');

        $otherName = DB::table('equipment')
            ->where('id', $otherEquipment)
            ->value('name');

        // Switch from the staff request to an independent borrower session.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->borrower, 'web');

        $response = $this->getResource('/api/loans/my');

        $response->assertOk();

        $response->assertJsonCount(1, 'loans');

        $response->assertJsonFragment([
            'item_name' => $ownName,
            'status' => 'active',
        ]);

        $response->assertJsonMissing([
            'item_name' => $otherName,
        ]);

        $loan = $response->json('loans.0');

        $this->assertArrayNotHasKey('borrower_id', $loan);
        $this->assertArrayNotHasKey('borrower_email', $loan);
        $this->assertArrayNotHasKey('borrower_name', $loan);
    }

    public function test_personal_loans_exclude_returned_equipment(): void
    {
        $loanId = $this->checkoutEquipment();

        $this->patchJson("/api/loans/{$loanId}/return", [
            'condition' => 'good',
        ])->assertOk();

        // Switch from the staff request to an independent borrower session.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->borrower, 'web');

        $response = $this->getResource('/api/loans/my');

        $response->assertOk();

        $response->assertExactJson([
            'message' => 'You currently have no active loans.',
            'loans' => [],
        ]);
    }

    /**
     * Verify native inventory availability throughout checkout,
     * return, and subsequent checkout of the same equipment.
     */
    public function test_returned_equipment_can_be_checked_out_again(): void
    {
        $this->assertInventoryStatus('available');

        $firstLoan = $this->checkoutEquipment();

        $this->assertInventoryStatus('checked_out');

        $this->patchJson("/api/loans/{$firstLoan}/return", [
            'condition' => 'good',
        ])->assertOk();

        $this->assertInventoryStatus('available');

        $secondLoan = $this->checkoutEquipment();

        $this->assertInventoryStatus('checked_out');

        $this->assertNotSame($firstLoan, $secondLoan);

        $this->assertSame(
            2,
            DB::table('loans')
                ->where('equipment_id', $this->equipmentId)
                ->count()
        );

        $this->assertSame(
            1,
            DB::table('loans')
                ->where('equipment_id', $this->equipmentId)
                ->whereNull('return_date')
                ->count()
        );

        $this->assertDatabaseHas('equipment', [
            'id' => $this->equipmentId,
            'status' => 'checked_out',
        ]);
    }

    public function test_equipment_with_loan_history_cannot_be_deleted(): void
    {
        $loanId = $this->checkoutEquipment();

        $this->patchJson("/api/loans/{$loanId}/return", [
            'condition' => 'good',
        ])->assertOk();

        $this->deleteJson("/api/equipment/{$this->equipmentId}")
            ->assertStatus(409);

        $this->assertDatabaseHas('equipment', [
            'id' => $this->equipmentId,
        ]);

        $this->assertDatabaseHas('loans', [
            'id' => $loanId,
        ]);
    }

    /**
     * Capture equipment attributes as displayed by native Laravel
     * inventory before a subsequent loan operation.
     */
    private function equipmentEditPayload(): array
    {
        $response = $this->getResource('/api/equipment');

        $response->assertOk();

        $matches = collect($response->json())
            ->whereStrict('id', $this->equipmentId);

        $this->assertCount(1, $matches);

        $equipment = $matches->first();

        return [
            'name' => $equipment['name'],
            'asset_tag' => $equipment['asset_tag'],
            'description' => $equipment['description'],
            'location' => $equipment['location'],
            'status' => $equipment['status'],
            'equipment_condition' => $equipment['equipment_condition'],
        ];
    }

    /**
     * Verify native Laravel modifications preserve checkout
     * changes committed through Laravel after an edit form opens.
     */
    public function test_native_update_preserves_later_checkout(): void
    {
        // Capture the equipment before checkout.
        $payload = $this->equipmentEditPayload();

        $this->assertSame('available', $payload['status']);

        // Complete the native checkout after opening the edit form.
        $loanId = $this->checkoutEquipment();

        $this->assertInventoryStatus('checked_out');

        $originalLoan = DB::table('loans')
            ->where('id', $loanId)
            ->first();

        $this->assertNotNull($originalLoan);

        $bridgeEnabled = config('auth_bridge.enabled');

        try {
            // Equipment modification must remain independent of Express.
            config(['auth_bridge.enabled' => false]);

            $response = $this->putJson(
                "/api/equipment/{$this->equipmentId}",
                [
                    ...$payload,
                    'location' => 'Updated Checkout Location',
                    'preserve_status' => true,
                    'preserve_condition' => true,
                ]
            );

            $response->assertOk();

            $response->assertExactJson([
                'message' => 'Equipment updated successfully',
            ]);

            $this->assertDatabaseHas('equipment', [
                'id' => $this->equipmentId,
                'location' => 'Updated Checkout Location',
                'status' => 'checked_out',
                'equipment_condition' => 'good',
            ]);

            $this->assertInventoryStatus('checked_out');

            $this->assertSame(
                (array) $originalLoan,
                (array) DB::table('loans')
                    ->where('id', $loanId)
                    ->first()
            );
        } finally {
            config(['auth_bridge.enabled' => $bridgeEnabled]);
        }
    }

    /**
     * Verify native Laravel equipment modifications preserve
     * every supported native return status and condition outcome.
     */
    #[DataProvider('returnConditionProvider')]
    public function test_native_update_preserves_native_return_outcomes(
        string $condition,
        string $expectedStatus,
        string $expectedCondition
    ): void {
        $loanId = $this->checkoutEquipment();

        // Simulate opening an edit form while equipment is checked out.
        $payload = $this->equipmentEditPayload();

        $this->assertSame('checked_out', $payload['status']);
        $this->assertSame('good', $payload['equipment_condition']);

        // Complete the return through Laravel.
        $this->patchJson("/api/loans/{$loanId}/return", [
            'condition' => $condition,
            'conditionNotes' => 'Native return verification',
        ])->assertOk();

        $this->assertDatabaseHas('equipment', [
            'id' => $this->equipmentId,
            'status' => $expectedStatus,
            'equipment_condition' => $expectedCondition,
        ]);

        $returnedLoan = DB::table('loans')
            ->where('id', $loanId)
            ->first();

        $this->assertNotNull($returnedLoan);
        $this->assertNotNull($returnedLoan->return_date);
        $this->assertNull($returnedLoan->active_equipment_id);

        $bridgeEnabled = config('auth_bridge.enabled');

        try {
            config(['auth_bridge.enabled' => false]);

            // Submit the original form values with an unrelated edit.
            $response = $this->putJson(
                "/api/equipment/{$this->equipmentId}",
                [
                    ...$payload,
                    'location' => 'Updated Return Location',
                    'preserve_status' => true,
                    'preserve_condition' => true,
                ]
            );

            $response->assertOk();

            $response->assertExactJson([
                'message' => 'Equipment updated successfully',
            ]);

            // Verify the native modification retained the return outcome.
            $this->assertDatabaseHas('equipment', [
                'id' => $this->equipmentId,
                'location' => 'Updated Return Location',
                'status' => $expectedStatus,
                'equipment_condition' => $expectedCondition,
            ]);

            $this->getResource('/api/equipment')
                ->assertOk()
                ->assertJsonFragment([
                    'id' => $this->equipmentId,
                    'location' => 'Updated Return Location',
                    'status' => $expectedStatus,
                    'equipment_condition' => $expectedCondition,
                ]);

            // Historical loan data must remain completely unchanged.
            $this->assertSame(
                (array) $returnedLoan,
                (array) DB::table('loans')
                    ->where('id', $loanId)
                    ->first()
            );
        } finally {
            config(['auth_bridge.enabled' => $bridgeEnabled]);
        }
    }

    /**
     * Verify native Laravel rejects conflicting equipment changes
     * while a Laravel-created checkout remains active.
     */
    public function test_native_management_protects_active_loans(): void
    {
        $loanId = $this->checkoutEquipment();

        $payload = $this->equipmentEditPayload();

        $originalEquipment = DB::table('equipment')
            ->where('id', $this->equipmentId)
            ->first();

        $originalLoan = DB::table('loans')
            ->where('id', $loanId)
            ->first();

        $this->assertNotNull($originalEquipment);
        $this->assertNotNull($originalLoan);

        $bridgeEnabled = config('auth_bridge.enabled');

        try {
            config(['auth_bridge.enabled' => false]);

            // Reject conflicting equipment status changes.
            $this->putJson("/api/equipment/{$this->equipmentId}", [
                ...$payload,
                'location' => 'Conflicting Location',
                'status' => 'available',
            ])->assertConflict()->assertExactJson([
                'error' => 'Equipment status cannot be changed while an active loan exists.',
            ]);

            // Reject deletion while the checkout remains active.
            $this->deleteJson("/api/equipment/{$this->equipmentId}")
                ->assertConflict()
                ->assertExactJson([
                    'error' => 'Equipment has related records and cannot be deleted',
                ]);

            $this->assertSame(
                (array) $originalEquipment,
                (array) DB::table('equipment')
                    ->where('id', $this->equipmentId)
                    ->first()
            );

            $this->assertSame(
                (array) $originalLoan,
                (array) DB::table('loans')
                    ->where('id', $loanId)
                    ->first()
            );

            $this->assertInventoryStatus('checked_out');
        } finally {
            config(['auth_bridge.enabled' => $bridgeEnabled]);
        }
    }
}
