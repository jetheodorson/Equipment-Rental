<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Populate development demonstration accounts.
 */
class UserSeeder extends DevelopmentSeeder
{
    /**
     * Create the original development accounts without
     * modifying existing application users.
     */
        public function run(bool $freshSeed = false): void
        {
            $this->assertSafeSeedingEnvironment();
            $this->assertCoordinatedSeeding($freshSeed);

        DB::transaction(function (): void {
            // Preserve existing accounts and prevent duplicate seeding.
            if (User::query()->exists()) {
                return;
            }

            $users = [
                [
                    'name' => 'Admin',
                    'email' => 'admin@example.com',
                    'role' => 'department_lead',
                ],
                [
                    'name' => 'Staff',
                    'email' => 'staff@example.com',
                    'role' => 'lab_staff',
                ],
                [
                    'name' => 'Borrower1',
                    'email' => 'borrower1@example.com',
                    'role' => 'borrower',
                ],
                [
                    'name' => 'Borrower2',
                    'email' => 'borrower2@example.com',
                    'role' => 'borrower',
                ],
                [
                    'name' => 'Borrower3',
                    'email' => 'borrower3@example.com',
                    'role' => 'borrower',
                ],
            ];

            foreach ($users as $attributes) {
                $user = new User();

                $user->name = $attributes['name'];
                $user->email = $attributes['email'];
                $user->role = $attributes['role'];
                $user->is_active = true;

                // The User model automatically hashes this password.
                $user->password_hash = 'password';

                $user->save();
            }
        });
    }
}
