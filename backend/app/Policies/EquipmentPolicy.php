<?php

namespace App\Policies;

use App\Models\Equipment;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class EquipmentPolicy
{
    /**
     * Determine whether the authenticated user can browse equipment.
     */
    public function viewAny(User $user): bool
    {
        $gate = Gate::forUser($user);

        return $gate->allows('access-borrower')
            || $gate->allows('access-staff');
    }

    /**
     * Determine whether the authenticated user can create equipment.
     */
    public function create(User $user): bool
    {
        return Gate::forUser($user)->allows('access-staff');
    }

    /**
     * Determine whether the authenticated user can update equipment.
     */
    public function update(User $user, Equipment $equipment): bool
    {
        return Gate::forUser($user)->allows('access-staff');
    }

    /**
     * Determine whether the authenticated user can delete equipment.
     *
     * Existing database relationship restrictions remain applicable.
     */
    public function delete(User $user, Equipment $equipment): bool
    {
        return Gate::forUser($user)->allows('access-staff');
    }

    /**
     * Determine whether the authenticated user can retrieve
     * loan history associated with an equipment item.
     */
    public function viewHistory(User $user, Equipment $equipment): bool
    {
        return Gate::forUser($user)->allows('access-staff');
    }
}
