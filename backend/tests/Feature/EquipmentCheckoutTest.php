<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

final class EquipmentCheckoutTest extends EquipmentCheckoutTestCase
{
    public function test_options_are_sorted_minimal_and_exclude_ineligible_accounts_and_equipment(): void
    {
        $first = Equipment::factory()->create(['name' => 'Camera', 'asset_tag' => 'CAM-01']);
        $last = Equipment::factory()->create(['name' => 'Tripod', 'asset_tag' => 'A']);
        $sam = User::factory()->create(['name' => 'Sam', 'email' => 'a@example.com']);
        $alex = User::factory()->create(['name' => 'Alex', 'email' => 'z@example.com']);
        User::factory()->create(['is_active' => false]);
        User::factory()->create(['role' => 'department_lead']);
        foreach (['checked_out', 'maintenance', 'retired'] as $status) {
            Equipment::factory()->create(['status' => $status]);
        }
        $response = $this->checkoutOptions()->assertOk()->assertExactJson([
            'equipment' => array_map(fn ($e) => $e->only(['id', 'name', 'asset_tag']), [$first, $this->item, $last]),
            'borrowers' => array_map(fn ($u) => $u->only(['id', 'name', 'email']), [$alex, $sam, $this->borrower]),
            'today' => DB::selectOne('SELECT CURDATE() AS today')->today,
            'default_due_date' => $this->payload['due_date'],
        ]);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertNoCheckout();
    }

    public static function checkouts(): array
    {
        return [['lab_staff', 0, false], ['department_lead', 60, true]];
    }

    #[DataProvider('checkouts')]
    public function test_native_checkout_updates_inventory_and_preserves_database_ownership(
        string $role, int $days, bool $bridge
    ): void {
        $this->actingAs(User::factory()->create(['role' => $role]), 'web');
        config(['auth_bridge.enabled' => $bridge]);
        DB::statement("SET SESSION time_zone = '+12:00'");
        try {
            $today = DB::selectOne('SELECT CURDATE() AS today')->today;
            $date = DB::selectOne("SELECT CURDATE() + INTERVAL {$days} DAY AS due")->due;
            $this->checkoutOptions()->assertOk()->assertJsonPath('today', $today)->assertJsonCount(1, 'equipment');
            $payload = ['due_date' => $date] + $this->payload;
            $this->postJson(self::CHECKOUT, $payload + [
                'id' => 900, 'active_equipment_id' => 901, 'checkout_date' => '1999-01-01',
                'return_date' => '2099-01-01', 'return_condition' => 'poor',
                'return_condition_notes' => 'forged', 'status' => 'retired',
                'created_at' => '1999-01-01', 'updated_at' => '1999-01-01',
            ])->assertOk()->assertExactJson(['message' => 'Equipment checked out successfully!']);

            $loan = Loan::sole();
            $this->assertNotSame(900, $loan->id);
            $this->assertTrue($loan->borrower->is($this->borrower));
            $this->assertTrue($loan->equipment->is($this->item));
            $this->assertSame($today, $loan->checkout_date->toDateString());
            $this->assertSame($today, $loan->created_at->toDateString());
            $this->assertSame($today, $loan->updated_at->toDateString());
            $this->assertDatabaseHas('loans', $payload + [
                'active_equipment_id' => $this->item->id, 'return_date' => null,
                'return_condition' => null, 'return_condition_notes' => null,
            ]);
            $this->assertSame('checked_out', $loan->equipment->status);
            $this->assertSame('good', $loan->equipment->equipment_condition);
            $this->checkoutOptions()->assertOk()->assertJsonCount(0, 'equipment');
            $this->get('/api/equipment')->assertOk()->assertJsonPath('0.status', 'checked_out');
            $this->postJson(self::CHECKOUT, $payload)->assertConflict()
                ->assertExactJson(['error' => 'Equipment is not available.']);
            $this->assertDatabaseCount('loans', 1);
            Http::assertNothingSent();
        } finally {
            DB::statement("SET SESSION time_zone = DEFAULT");
        }
    }

    public function test_returned_history_is_unchanged_when_equipment_is_checked_out_again(): void
    {
        $old = Loan::factory()->create([
            'equipment_id' => $this->item->id, 'borrower_id' => $this->borrower->id,
            'checkout_date' => now()->subDays(20), 'due_date' => now()->subDays(6)->toDateString(),
            'return_date' => now()->subDays(5), 'return_condition' => 'good',
        ])->refresh();
        $this->checkoutOptions()->assertOk()->assertJsonCount(1, 'equipment');
        $this->postJson(self::CHECKOUT, $this->payload)->assertOk();
        $this->assertSame($old->getAttributes(), $old->fresh()->getAttributes());
        $this->assertDatabaseCount('loans', 2);
        $this->assertSame(1, $this->item->loans()->whereNull('return_date')->count());
    }

    public function test_stale_available_status_cannot_hide_an_overdue_loan(): void
    {
        $old = Loan::factory()->create([
            'equipment_id' => $this->item->id, 'checkout_date' => now()->subDays(8),
            'due_date' => now()->subDays(2)->toDateString(),
        ])->refresh();
        $this->checkoutOptions()->assertOk()->assertJsonCount(0, 'equipment');
        $this->postJson(self::CHECKOUT, $this->payload)->assertConflict()
            ->assertExactJson(['error' => 'Equipment is not available.']);
        $this->assertDatabaseCount('loans', 1);
        $this->assertSame($old->getAttributes(), $old->fresh()->getAttributes());
        $this->assertSame('available', $this->item->fresh()->status);
    }

    public function test_invalid_identifiers_and_dates_never_create_a_loan(): void
    {
        foreach (['equipment_id' => 'equipment', 'borrower_id' => 'borrower'] as $key => $name) {
            $missing = $this->payload;
            unset($missing[$key]);
            $this->postJson(self::CHECKOUT, $missing)->assertStatus(400);
            foreach ([null, false, true, 0, -1, 1.2, '1', '1e0', ' ', [], [1], 2147483648] as $value) {
                $this->postJson(self::CHECKOUT, [$key => $value] + $this->payload)->assertStatus(400)
                    ->assertExactJson(['error' => "A valid {$name} ID is required."]);
            }
        }
        $this->postJson(self::CHECKOUT, [])->assertStatus(400)
            ->assertExactJson(['error' => 'A due date is required for equipment checkout.']);
        foreach ([null, '', '  ', false, [], 123] as $date) {
            $this->postJson(self::CHECKOUT, ['due_date' => $date] + $this->payload)->assertStatus(400)
                ->assertExactJson(['error' => 'A due date is required for equipment checkout.']);
        }
        foreach (['2030-02-29', '2030-04-31', '2030-2-01', ' 2030-01-01', '2030-01-01T00:00:00Z', "2030-01-01\n"] as $date) {
            $this->postJson(self::CHECKOUT, ['due_date' => $date] + $this->payload)->assertStatus(400)
                ->assertExactJson(['error' => 'Due date must be a valid date in YYYY-MM-DD format.']);
        }
        $this->postJson(self::CHECKOUT, ['due_date' => '2000-01-01'] + $this->payload)->assertStatus(400)
            ->assertExactJson(['error' => "Due date cannot be earlier than today's date."]);
        $this->assertNoCheckout();
    }

    public function test_missing_records_and_ineligible_borrowers_are_distinct(): void
    {
        foreach (['equipment_id' => 'Equipment', 'borrower_id' => 'Borrower'] as $key => $name) {
            $this->postJson(self::CHECKOUT, [$key => 99999] + $this->payload)->assertNotFound()
                ->assertExactJson(['error' => "{$name} not found."]);
        }
        foreach ([['borrower', false], ['lab_staff', true], ['department_lead', true]] as [$role, $active]) {
            $target = User::factory()->create(['role' => $role, 'is_active' => $active]);
            $this->postJson(self::CHECKOUT, ['borrower_id' => $target->id] + $this->payload)
                ->assertConflict()->assertExactJson(['error' => 'Only active borrowers can receive equipment.']);
        }
        $this->assertNoCheckout();
    }

    public function test_unavailable_status_alone_blocks_checkout(): void
    {
        foreach (['maintenance', 'retired', 'checked_out'] as $status) {
            $item = Equipment::factory()->create(['status' => $status]);
            $this->postJson(self::CHECKOUT, ['equipment_id' => $item->id] + $this->payload)
                ->assertConflict()->assertExactJson(['error' => 'Equipment is not available.']);
            $this->assertSame($status, $item->fresh()->status);
        }
        $this->assertNoCheckout();
    }
}
