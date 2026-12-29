<?php

namespace Tests\Feature;

use App\Models\Loan;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;

final class EquipmentReturnConcurrencyTest extends EquipmentCheckoutTestCase
{
    use RunsConcurrentLoanRequests;
    use RunsConcurrentManagementTransactions;

    private string $target;
    private Loan $loan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->postJson(self::CHECKOUT, $this->payload)->assertOk();
        $this->loan = Loan::sole();
        $this->target = "/api/loans/{$this->loan->id}/return";
    }

    public function test_only_the_winning_return_controls_both_records(): void
    {
        $lead = User::factory()->create(['role' => 'department_lead']);
        $requests = [
            [$this->staff->id, ['condition' => 'working', 'conditionNotes' => 'A'], $this->target, 'PATCH'],
            [$lead->id, ['condition' => 'damaged', 'conditionNotes' => 'B'], $this->target, 'PATCH'],
        ];
        $responses = $this->raceLoanRequests($requests);
        $winner = $responses[0][0] === 200 ? 0 : 1;
        $this->assertSame([200, ['message' => 'Equipment returned successfully!']], $responses[$winner]);
        $this->assertSame([404, ['error' => 'No active loans with the id provided.']], $responses[1 - $winner]);
        $loan = Loan::sole();
        $this->assertNull($loan->active_equipment_id);
        $this->assertNotNull($loan->return_date);
        $this->assertSame($requests[$winner][1]['condition'], $loan->return_condition);
        $this->assertSame($requests[$winner][1]['conditionNotes'], $loan->return_condition_notes);
        $this->assertSame($winner ? 'maintenance' : 'available', $loan->equipment->status);
        $this->assertSame($winner ? 'damaged' : 'good', $loan->equipment->equipment_condition);
    }

    public static function conditions(): array
    {
        return [['working'], ['missing_parts']];
    }

    #[DataProvider('conditions')]
    public function test_competing_checkout_observes_a_serial_outcome(string $condition): void
    {
        $lead = User::factory()->create(['role' => 'department_lead']);
        $next = User::factory()->create();
        [$return, $checkout] = $this->raceLoanRequests([
            [$this->staff->id, ['condition' => $condition], $this->target, 'PATCH'],
            [$lead->id, ['borrower_id' => $next->id] + $this->payload, self::CHECKOUT, 'POST'],
        ]);
        $this->assertSame(200, $return[0]);
        $this->assertNotNull($this->loan->refresh()->return_date);
        $this->assertSame($condition, $this->loan->return_condition);
        $this->assertNull($this->loan->active_equipment_id);
        $this->assertSame($this->borrower->id, $this->loan->borrower_id);

        if ($checkout[0] === 200) {
            $this->assertSame('working', $condition);
            $this->assertDatabaseCount('loans', 2);
            $active = Loan::whereNull('return_date')->sole();
            $this->assertSame($next->id, $active->borrower_id);
            $this->assertSame($this->item->id, $active->active_equipment_id);
            $this->assertSame('checked_out', $this->item->fresh()->status);
        } else {
            $this->assertSame([409, ['error' => 'Equipment is not available.']], $checkout);
            $this->assertDatabaseCount('loans', 1);
            $this->assertSame($condition === 'working' ? 'available' : 'maintenance', $this->item->fresh()->status);
        }
    }

    public static function revocations(): array
    {
        return [['role', 'borrower', 403], ['is_active', 0, 401]];
    }

    #[DataProvider('revocations')]
    public function test_actor_is_reauthorized_after_waiting_for_locks(string $field, string|int $value, int $status): void
    {
        $this->runConcurrentTransaction([
            ['sql' => "UPDATE users SET {$field} = ? WHERE id = ?", 'bindings' => [$value, $this->staff->id]],
        ], fn () => $this->patchJson($this->target, ['condition' => 'working']), 'user_lock')
            ->assertStatus($status);
        $this->assertNull($this->loan->fresh()->return_date);
        $this->assertSame('checked_out', $this->item->fresh()->status);
    }
}
