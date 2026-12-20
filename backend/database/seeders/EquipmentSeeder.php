<?php

namespace Database\Seeders;

use App\Models\Equipment;
use Illuminate\Support\Facades\DB;

/**
 * Populate development demonstration equipment.
 */
class EquipmentSeeder extends DevelopmentSeeder
{
    /**
     * Create the original development inventory without
     * modifying existing equipment records.
     */
        public function run(bool $freshSeed = false): void
        {
            $this->assertSafeSeedingEnvironment();
            $this->assertCoordinatedSeeding($freshSeed);

        DB::transaction(function (): void {
            // Preserve existing inventory and prevent duplicate seeding.
            if (Equipment::query()->exists()) {
                return;
            }

            $equipment = [
                [
                    'name' => 'Dell Latitude 5420',
                    'asset_tag' => 'EQ-001',
                    'description' => 'Dell laptop for student coursework and programming.',
                    'location' => 'Computer Lab A',
                    'status' => 'available',
                    'equipment_condition' => 'excellent',
                ],
                [
                    'name' => 'Canon EOS Rebel T7',
                    'asset_tag' => 'EQ-002',
                    'description' => 'Digital DSLR camera with an 18-55mm lens.',
                    'location' => 'Media Lab',
                    'status' => 'available',
                    'equipment_condition' => 'good',
                ],
                [
                    'name' => 'Epson PowerLite Projector',
                    'asset_tag' => 'EQ-003',
                    'description' => 'Portable classroom projector with HDMI support.',
                    'location' => 'Equipment Storage A',
                    'status' => 'available',
                    'equipment_condition' => 'good',
                ],
                [
                    'name' => 'Logitech C920 Webcam',
                    'asset_tag' => 'EQ-004',
                    'description' => '1080p webcam for video conferencing.',
                    'location' => 'Computer Lab B',
                    'status' => 'available',
                    'equipment_condition' => 'excellent',
                ],
                [
                    'name' => 'HP EliteDisplay Monitor',
                    'asset_tag' => 'EQ-005',
                    'description' => '24-inch monitor with HDMI and DisplayPort.',
                    'location' => 'Computer Lab A',
                    'status' => 'available',
                    'equipment_condition' => 'fair',
                ],
                [
                    'name' => 'Blue Yeti Microphone',
                    'asset_tag' => 'EQ-006',
                    'description' => 'USB microphone for recording and streaming.',
                    'location' => 'Media Lab',
                    'status' => 'available',
                    'equipment_condition' => 'good',
                ],
                [
                    'name' => 'Lenovo ThinkPad T14',
                    'asset_tag' => 'EQ-007',
                    'description' => 'Business laptop with 16GB RAM and 512GB SSD.',
                    'location' => 'Maintenance Room',
                    'status' => 'maintenance',
                    'equipment_condition' => 'poor',
                ],
                [
                    'name' => 'Sony WH-1000XM4 Headphones',
                    'asset_tag' => 'EQ-008',
                    'description' => 'Wireless noise-canceling headphones.',
                    'location' => 'Media Lab',
                    'status' => 'available',
                    'equipment_condition' => 'excellent',
                ],
                [
                    'name' => 'Wacom Intuos Drawing Tablet',
                    'asset_tag' => 'EQ-009',
                    'description' => 'Graphics drawing tablet with pressure-sensitive pen.',
                    'location' => 'Design Lab',
                    'status' => 'available',
                    'equipment_condition' => 'good',
                ],
                [
                    'name' => 'Samsung Galaxy Tab S7',
                    'asset_tag' => 'EQ-010',
                    'description' => 'Android tablet for classroom and lab use.',
                    'location' => 'Retired Equipment Storage',
                    'status' => 'retired',
                    'equipment_condition' => 'damaged',
                ],
            ];

            foreach ($equipment as $attributes) {
                $item = new Equipment();

                $item->name = $attributes['name'];
                $item->asset_tag = $attributes['asset_tag'];
                $item->description = $attributes['description'];
                $item->location = $attributes['location'];
                $item->status = $attributes['status'];
                $item->equipment_condition = $attributes['equipment_condition'];

                $item->save();
            }
        });
    }
}
