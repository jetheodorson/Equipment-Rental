<?php

namespace Database\Seeders;

use App\Models\Equipment;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Populate development demonstration loans.
 */
class LoanSeeder extends DevelopmentSeeder
{
    /**
     * Create active, overdue, and returned demonstration loans.
     *
     * Only allow execution through the coordinated database seeder
     * after the application tables have been verified as empty.
     */
    public function run(bool $freshSeed = false): void
    {
        $this->assertSafeSeedingEnvironment();

        if (!$freshSeed || DB::transactionLevel() === 0) {
            throw new RuntimeException(
                'Loan seeding must be executed through DatabaseSeeder.'
            );
        }

        // Preserve existing loan history.
        if (Loan::query()->exists()) {
            return;
        }

        $now = now()->startOfSecond();

        $loans = [
            // Overdue loans.
            [
                'email' => 'borrower1@example.com',
                'asset_tag' => 'EQ-001',
                'checkout_date' => $now->copy()->subDays(30),
                'due_date' => $now->copy()->subDays(20)->toDateString(),
                'return_date' => null,
                'return_condition' => null,
                'return_condition_notes' => null,
            ],
            [
                'email' => 'borrower1@example.com',
                'asset_tag' => 'EQ-002',
                'checkout_date' => $now->copy()->subDays(15),
                'due_date' => $now->copy()->subDays(7)->toDateString(),
                'return_date' => null,
                'return_condition' => null,
                'return_condition_notes' => null,
            ],

            // Active loans that are not overdue.
            [
                'email' => 'borrower2@example.com',
                'asset_tag' => 'EQ-003',
                'checkout_date' => $now->copy()->subDays(2),
                'due_date' => $now->copy()->addDays(5)->toDateString(),
                'return_date' => null,
                'return_condition' => null,
                'return_condition_notes' => null,
            ],
            [
                'email' => 'borrower3@example.com',
                'asset_tag' => 'EQ-004',
                'checkout_date' => $now->copy()->subDays(4),
                'due_date' => $now->copy()->addDays(3)->toDateString(),
                'return_date' => null,
                'return_condition' => null,
                'return_condition_notes' => null,
            ],

            // Previously returned loans.
            [
                'email' => 'borrower2@example.com',
                'asset_tag' => 'EQ-005',
                'checkout_date' => $now->copy()->subDays(21),
                'due_date' => $now->copy()->subDays(14)->toDateString(),
                'return_date' => $now->copy()->subDays(16),
                'return_condition' => 'working',
                'return_condition_notes' => 'Returned in working condition.',
            ],
            [
                'email' => 'borrower3@example.com',
                'asset_tag' => 'EQ-006',
                'checkout_date' => $now->copy()->subDays(14),
                'due_date' => $now->copy()->subDays(7)->toDateString(),
                'return_date' => $now->copy()->subDays(8),
                'return_condition' => 'good',
                'return_condition_notes' => 'All accessories included.',
            ],
        ];

        foreach ($loans as $attributes) {
            // Resolve the intended borrower without assuming numeric IDs.
            $borrower = User::query()
                ->where('email', $attributes['email'])
                ->where('role', 'borrower')
                ->where('is_active', true)
                ->firstOrFail();

            // Only available equipment may receive demonstration loans.
            $equipment = Equipment::query()
                ->where('asset_tag', $attributes['asset_tag'])
                ->where('status', 'available')
                ->lockForUpdate()
                ->firstOrFail();

            $loan = new Loan();

            $loan->borrower_id = $borrower->id;
            $loan->equipment_id = $equipment->id;
            $loan->setAttribute('checkout_date', $attributes['checkout_date']);
            $loan->setAttribute('due_date', $attributes['due_date']);
            $loan->setAttribute('return_date', $attributes['return_date']);
            $loan->return_condition = $attributes['return_condition'];
            $loan->return_condition_notes = $attributes['return_condition_notes'];

            $loan->save();

            // Only unreturned loans change equipment availability.
            if ($attributes['return_date'] === null) {
                $equipment->status = 'checked_out';
                $equipment->save();
            }
        }
    }
}
