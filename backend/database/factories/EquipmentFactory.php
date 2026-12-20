<?php

namespace Database\Factories;

use App\Models\Equipment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Equipment>
 */
class EquipmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->randomElement([
                'Laptop',
                'Projector',
                'Digital Camera',
                'Tablet',
                'Microphone',
                'Tripod',
            ]),
            'asset_tag' => fake()->unique()->bothify('EQ-####-????'),
            'description' => fake()->sentence(),
            'location' => 'Room ' . fake()->numberBetween(100, 499),
            'status' => 'available',
            'equipment_condition' => 'good',
        ];
    }
}
