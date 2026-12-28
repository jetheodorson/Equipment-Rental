<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\Loan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

final class EquipmentCheckoutIntegrityTest extends EquipmentCheckoutTestCase
{
    public static function failures(): array
    {
        return [
            [Loan::class, 'creating'], [Loan::class, 'created'],
            [Equipment::class, 'updating'], [Equipment::class, 'updated'],
        ];
    }

    #[DataProvider('failures')]
    public function test_both_writes_roll_back_on_cancellation_or_exception(string $model, string $event): void
    {
        $before = $this->item->fresh()->getAttributes();
        $inside = false;
        Event::listen("eloquent.{$event}: ".$model, static function () use ($event, &$inside) {
            $inside = DB::transactionLevel() > 0;
            if (str_ends_with($event, 'ing')) {
                return false;
            }

            throw new RuntimeException('Private failure details');
        });
        $this->postJson(self::CHECKOUT, $this->payload)->assertStatus(500)
            ->assertExactJson(['error' => 'An internal server error occurred.']);
        $this->assertTrue($inside);
        $this->assertSame($before, $this->item->fresh()->getAttributes());
        $this->assertNoCheckout();
    }

    public static function constraints(): array
    {
        return [
            ['active', 409, 'Equipment is not available.'],
            ['date', 400, "Due date cannot be earlier than today's date."],
            ['equipment_id', 404, 'Equipment not found.'],
            ['borrower_id', 404, 'Borrower not found.'],
        ];
    }

    #[DataProvider('constraints')]
    public function test_mysql_rejections_are_sanitized_and_rolled_back(string $constraint, int $status, string $error): void
    {
        // Force real MySQL constraints to fire after the application checks.
        Event::listen('eloquent.creating: '.Loan::class, function (Loan $loan) use ($constraint): void {
            if ($constraint === 'active') {
                DB::table('loans')->insert($this->payload);
            } elseif ($constraint === 'date') {
                $loan->due_date = '2000-01-01';
            } else {
                $loan->{$constraint} = 99999;
            }
        });
        $this->postJson(self::CHECKOUT, $this->payload)->assertStatus($status)
            ->assertExactJson(['error' => $error]);
        $this->assertNoCheckout();
    }
}
