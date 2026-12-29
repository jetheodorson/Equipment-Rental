<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

final class EquipmentReturnTest extends EquipmentCheckoutTestCase
{
    private Loan $loan;
    private string $target;

    protected function setUp(): void
    {
        parent::setUp();
        $this->postJson(self::CHECKOUT, $this->payload)->assertOk();
        $this->loan = Loan::sole();
        $this->item->refresh();
        $this->target = "/api/loans/{$this->loan->id}/return";
    }

    private function assertUnchanged(): void
    {
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame($this->loan->getAttributes(), $this->loan->fresh()->getAttributes());
        $this->assertSame($this->item->getAttributes(), $this->item->fresh()->getAttributes());
        Http::assertNothingSent();
    }

    public function test_overdue_return_uses_database_time_and_preserves_history_across_recheckout(): void
    {
        config(['auth_bridge.enabled' => true]);
        $this->actingAs(User::factory()->create(['role' => 'department_lead']), 'web');
        DB::statement("SET SESSION time_zone = '+12:00'");
        try {
            DB::table('loans')->where('id', $this->loan->id)->update([
                'checkout_date' => DB::raw('NOW() - INTERVAL 20 DAY'),
                'due_date' => DB::raw('CURDATE() - INTERVAL 6 DAY'),
            ]);
            $original = $this->loan->refresh()->getAttributes();
            $start = DB::selectOne('SELECT NOW() AS dt')->dt;
            $this->patchJson($this->target, [
                'condition' => " \u{FEFF}WoRkInG\t", 'conditionNotes' => "  José ✓\n",
                'id' => 999, 'equipment_id' => 999, 'borrower_id' => 999, 'status' => 'retired',
                'checkout_date' => '1999-01-01', 'due_date' => '2000-01-01', 'return_date' => '2099-01-01',
                'return_condition' => 'poor', 'return_condition_notes' => 'fake', 'active_equipment_id' => 999,
                'created_at' => '1999-01-01', 'updated_at' => '1999-01-01',
            ])->assertOk()->assertExactJson(['message' => 'Equipment returned successfully!']);
            $closed = $this->loan->refresh()->getAttributes();
            foreach (['id', 'borrower_id', 'equipment_id', 'checkout_date', 'due_date', 'created_at'] as $key) {
                $this->assertSame($original[$key], $closed[$key]);
            }
            $this->assertGreaterThanOrEqual($start, $closed['return_date']);
            $this->assertLessThanOrEqual(DB::selectOne('SELECT NOW() AS dt')->dt, $closed['return_date']);
            $this->assertNull($closed['active_equipment_id']);
            $this->assertSame('working', $closed['return_condition']);
            $this->assertSame('José ✓', $closed['return_condition_notes']);
            $this->assertSame('good', $this->item->fresh()->equipment_condition);
            $this->checkoutOptions()->assertOk()->assertJsonPath('equipment.0.id', $this->item->id);

            $this->postJson(self::CHECKOUT, $this->payload)->assertOk();
            $this->patchJson($this->target, ['condition' => 'damaged'])->assertNotFound()
                ->assertExactJson(['error' => 'No active loans with the id provided.']);
            $this->assertSame($closed, $this->loan->fresh()->getAttributes());
            $this->assertDatabaseCount('loans', 2);
            $this->assertNotSame($this->loan->id, Loan::whereNull('return_date')->sole()->id);
            $this->assertSame('checked_out', $this->item->fresh()->status);
            Http::assertNothingSent();
        } finally {
            DB::statement('SET SESSION time_zone = DEFAULT');
        }
    }

    public static function outcomes(): array
    {
        return [
            ['working', 'good', 'available', null, null],
            ['excellent', 'excellent', 'available', '  ', null],
            ['good', 'good', 'available', '0', '0'],
            ['fair', 'fair', 'available', ' ok ', 'ok'],
            ['poor', 'poor', 'maintenance', null, null],
            ['damaged', 'damaged', 'maintenance', ' dent ', 'dent'],
            ['missing_parts', 'good', 'maintenance', ' cap ', 'cap'],
        ];
    }

    #[DataProvider('outcomes')]
    public function test_native_return_preserves_condition_rules_even_after_borrower_deactivation(
        string $condition, string $physical, string $status, ?string $notes, ?string $expected
    ): void {
        $this->borrower->is_active = false;
        $this->borrower->save();
        $this->assertFalse($this->borrower->fresh()->is_active);
        $this->patchJson($this->target, ['condition' => $condition, 'conditionNotes' => $notes])
            ->assertOk()->assertExactJson(['message' => 'Equipment returned successfully!']);
        $this->assertDatabaseHas('loans', [
            'id' => $this->loan->id, 'return_condition' => $condition, 'return_condition_notes' => $expected,
            'active_equipment_id' => null,
        ]);
        $this->assertDatabaseHas('equipment', [
            'id' => $this->item->id, 'status' => $status, 'equipment_condition' => $physical,
        ]);
        $this->checkoutOptions()->assertOk()->assertJsonCount($status === 'available' ? 1 : 0, 'equipment');
        Http::assertNothingSent();
    }

    public function test_guest_inactive_staff_and_borrower_cannot_return_even_their_own_loan(): void
    {
        $inactive = User::factory()->create(['role' => 'department_lead', 'is_active' => false]);
        foreach ([[null, 401], [$inactive, 401], [$this->borrower, 403]] as [$user, $status]) {
            $user ? $this->actingAs($user, 'web') : $this->actingAsGuest('web');
            $this->patchJson($this->target, ['condition' => 'working'])->assertStatus($status);
        }
        $this->assertUnchanged();
    }

    public function test_bad_identifiers_and_invalid_input_leave_the_checkout_intact(): void
    {
        foreach (['0', '-1', '01', '1.0', 'x', '2147483648', '99999'] as $id) {
            $this->patchJson("/api/loans/{$id}/return", ['condition' => 'working'])->assertNotFound();
        }
        foreach ([['condition' => 'bad'], ['condition' => 'good', 'conditionNotes' => []]] as $body) {
            $this->patchJson('/api/loans/99999/return', $body)->assertNotFound()
                ->assertExactJson(['error' => 'No active loans with the id provided.']);
        }
        $this->patchJson($this->target, [])->assertStatus(400);
        foreach ([null, 1, true, [], '', '  '] as $condition) {
            $this->patchJson($this->target, compact('condition'))->assertStatus(400)
                ->assertExactJson(['error' => 'A valid return condition is required.']);
        }
        $this->patchJson($this->target, ['condition' => 'broken'])->assertStatus(400)
            ->assertExactJson(['error' => 'Invalid return condition.']);
        foreach ([0, false, [], ['text' => 'note']] as $notes) {
            $this->patchJson($this->target, ['condition' => 'good', 'conditionNotes' => $notes])
                ->assertStatus(400)->assertExactJson(['error' => 'Condition notes must be text.']);
        }
        $this->patchJson($this->target, ['condition' => 'good', 'conditionNotes' => str_repeat('é', 32768)])
            ->assertStatus(400)->assertExactJson(['error' => 'Condition notes exceed 65535 bytes.']);
        $this->assertUnchanged();
    }

    public function test_notes_at_the_text_byte_limit_preserve_internal_whitespace(): void
    {
        $notes = 'é'.str_repeat(' ', 65532).'X';
        $this->patchJson($this->target, ['condition' => 'good', 'conditionNotes' => ' '.$notes.' '])
            ->assertOk();
        $this->assertSame($notes, $this->loan->fresh()->return_condition_notes);
    }

    public function test_only_direct_json_patches_are_accepted(): void
    {
        $this->patchJson($this->target.'?force=1', ['condition' => 'working'])->assertStatus(400);
        $this->postJson($this->target, ['condition' => 'working'], ['X-HTTP-Method-Override' => 'PATCH'])
            ->assertStatus(400);
        $this->call('PATCH', $this->target, [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"condition":')
            ->assertStatus(400)->assertExactJson(['error' => 'Invalid JSON request.']);
        $this->call('PATCH', $this->target, [], [], [], ['CONTENT_TYPE' => 'text/plain'], '{}')
            ->assertStatus(415)->assertExactJson(['error' => 'Unsupported content type.']);
        $this->assertUnchanged();
    }

    public function test_future_checkout_cannot_be_closed_with_a_forged_date(): void
    {
        DB::table('loans')->where('id', $this->loan->id)->update([
            'checkout_date' => DB::raw('NOW() + INTERVAL 1 DAY'),
        ]);
        $this->loan->refresh();
        $this->patchJson($this->target, ['condition' => 'working', 'return_date' => '2099-01-01'])
            ->assertConflict()->assertExactJson(['error' => 'Return date cannot precede checkout date.']);
        $this->assertUnchanged();
    }

    public static function failures(): array
    {
        return [['cancel'], ['exception'], ['constraint']];
    }

    #[DataProvider('failures')]
    public function test_failure_after_loan_closure_rolls_back_both_records(string $failure): void
    {
        $closedInside = false;
        $event = $failure === 'cancel' ? 'updating' : 'updated';
        Event::listen("eloquent.{$event}: ".Equipment::class, function () use ($failure, &$closedInside) {
            $closedInside = DB::transactionLevel() > 0 && $this->loan->fresh()->return_date !== null;
            if ($failure === 'cancel') {
                return false;
            }
            if ($failure === 'constraint') {
                DB::table('loans')->where('id', $this->loan->id)->update([
                    'return_date' => DB::raw('checkout_date - INTERVAL 1 DAY'),
                ]);

                return true;
            }
            throw new RuntimeException('Private database details');
        });
        $this->patchJson($this->target, ['condition' => 'damaged'])->assertStatus(500)
            ->assertExactJson(['error' => 'An internal server error occurred.']);
        $this->assertTrue($closedInside);
        $this->assertUnchanged();
    }
}
