<?php

namespace Tests\Feature;

use App\Models\Loan;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;

final class EquipmentCheckoutConcurrencyTest extends EquipmentCheckoutTestCase
{
    use RunsConcurrentLoanRequests;
    use RunsConcurrentManagementTransactions;

    public static function accountChanges(): array
    {
        return [
            ['borrower', 'role', 'lab_staff', 409],
            ['borrower', 'is_active', 0, 409],
            ['staff', 'role', 'borrower', 403],
            ['staff', 'is_active', 0, 401],
        ];
    }

    #[DataProvider('accountChanges')]
    public function test_checkout_uses_locked_account_state(
        string $account, string $field, string|int $value, int $status
    ): void {
        $this->runConcurrentTransaction([
            [
                'sql' => "UPDATE users SET {$field} = ? WHERE id = ?",
                'bindings' => [$value, $this->{$account}->id],
            ],
        ], fn () => $this->postJson(self::CHECKOUT, $this->payload), 'user_lock')
            ->assertStatus($status);
        $this->assertNoCheckout();
    }

    public function test_two_concurrent_native_requests_create_exactly_one_active_loan(): void
    {
        $lead = User::factory()->create(['role' => 'department_lead']);
        $other = User::factory()->create();
        $requests = [
            [$this->staff->id, $this->payload, self::CHECKOUT, 'POST'],
            [$lead->id, ['borrower_id' => $other->id] + $this->payload, self::CHECKOUT, 'POST'],
        ];

        $results = [];
        foreach ($this->raceLoanRequests($requests) as $index => [$status, $body]) {
            $results[$status] = [$requests[$index][1]['borrower_id'], $body];
        }
        $this->assertArrayHasKey(200, $results);
        $this->assertArrayHasKey(409, $results);
        $this->assertSame(['message' => 'Equipment checked out successfully!'], $results[200][1]);
        $this->assertSame(['error' => 'Equipment is not available.'], $results[409][1]);
        $loan = Loan::sole();
        $this->assertSame($results[200][0], $loan->borrower_id);
        $this->assertSame($this->item->id, $loan->active_equipment_id);
        $this->assertSame('checked_out', $this->item->fresh()->status);
    }
}
