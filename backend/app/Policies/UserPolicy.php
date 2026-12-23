<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class UserPolicy
{
    /**
     * Determine whether the authenticated user can list registered users.
     */
    public function viewAny(User $user): bool
    {
        return Gate::forUser($user)->allows('access-staff');
    }

    /**
     * Determine whether the authenticated user can create an account
     * with the requested application role.
     */
    public function create(
        User $user,
        ?string $requestedRole = null
    ): bool {
        if ($requestedRole === null
            || UserRole::tryFrom($requestedRole) === null) {
            return false;
        }

        $gate = Gate::forUser($user);

        // Department Leads can create any recognized account role.
        if ($gate->allows('access-department-lead')) {
            return true;
        }

        // Lab Staff can create borrower accounts only.
        return $gate->allows('access-staff')
            && $requestedRole === UserRole::Borrower->value;
    }

    /**
     * Determine whether the authenticated user can update an account
     * while enforcing existing and requested role restrictions.
     */
    public function update(
        User $user,
        User $target,
        ?string $requestedRole = null
    ): bool {
        if ($requestedRole === null
            || UserRole::tryFrom($requestedRole) === null) {
            return false;
        }

        $gate = Gate::forUser($user);

        // Department Leads can manage all recognized account roles.
        if ($gate->allows('access-department-lead')) {
            return true;
        }

        // Lab Staff can modify existing borrower accounts only.
        // The requested role must also remain borrower.
        return $gate->allows('access-staff')
            && $target->role === UserRole::Borrower->value
            && $requestedRole === UserRole::Borrower->value;
    }

    /**
     * Determine whether the authenticated user can delete an account.
     */
    public function delete(User $user, User $target): bool
    {
        // Prevent deletion of the authenticated user's own account.
        if ($user->is($target)) {
            return false;
        }

        $gate = Gate::forUser($user);

        // Department Leads can delete other eligible accounts.
        if ($gate->allows('access-department-lead')) {
            return true;
        }

        // Lab Staff can delete borrower accounts only.
        return $gate->allows('access-staff')
            && $target->role === UserRole::Borrower->value;
    }
}
