<?php

namespace Database\Factories;

use App\Models\Equipment;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Loan>
 */
class LoanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $checkoutDate = now()->startOfSecond();

        return [
            'borrower_id' => User::factory(),
            'equipment_id' => Equipment::factory()->state([
                'status' => 'checked_out',
            ]),
            'checkout_date' => $checkoutDate,
            'due_date' => $checkoutDate->copy()->addDays(7)->toDateString(),
            'return_date' => null,
            'return_condition' => null,
            'return_condition_notes' => null,
        ];
    }
}
