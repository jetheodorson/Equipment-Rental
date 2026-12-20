<?php

namespace Database\Seeders;

use App\Models\Equipment;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Support\Facades\DB;

/**
 * Coordinate development database seeding while preserving
 * existing application records and relationships.
 */
class DatabaseSeeder extends DevelopmentSeeder
{
    use WithoutModelEvents;

    /**
     * Populate an empty development or testing database.
     */
    public function run(): void
    {
        $this->assertSafeSeedingEnvironment();

        DB::transaction(function (): void {
            // Never introduce demonstration data into an application
            // database that already contains business records.
            if (
                User::query()->exists()
                || Equipment::query()->exists()
                || Loan::query()->exists()
            ) {
                $this->command?->warn(
                    'Existing application data detected. Database seeding skipped.'
                );

                return;
            }

            // Authorize coordinated seeding only after confirming
            // that all application tables are initially empty.
            $this->callWith(UserSeeder::class, [
                'freshSeed' => true,
            ]);

            $this->callWith(EquipmentSeeder::class, [
                'freshSeed' => true,
            ]);

            $this->callWith(LoanSeeder::class, [
                'freshSeed' => true,
            ]);
        });
    }
}
