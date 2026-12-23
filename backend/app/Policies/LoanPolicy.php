<?php

namespace App\Policies;

use App\Models\Loan;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class LoanPolicy
{
    /**
     * Determine whether the authenticated user can retrieve
     * their personal outstanding loan collection.
     */
    public function viewMyLoans(User $user): bool
    {
        return Gate::forUser($user)->allows('access-borrower');
    }

    /**
     * Determine whether an individual outstanding loan belongs
     * to the authenticated borrower.
     */
    public function viewOwnLoan(User $user, Loan $loan): bool
    {
        if (! $this->viewMyLoans($user)) {
            return false;
        }

        // Require an established account identifier.
        if ($user->getKey() === null) {
            return false;
        }

        // Require the loan ownership and return status attributes.
        $attributes = $loan->getAttributes();

        if (! array_key_exists('borrower_id', $attributes)
            || ! array_key_exists('return_date', $attributes)) {
            return false;
        }

        // Restrict personal loan access to outstanding loans
        // belonging to the authenticated borrower.
        return $loan->borrower_id === $user->getKey()
            && $loan->return_date === null;
    }

    /**
     * Determine whether the authenticated user can retrieve all loans.
     */
    public function viewAny(User $user): bool
    {
        return Gate::forUser($user)->allows('access-staff');
    }

    /**
     * Determine whether the authenticated user can retrieve
     * available equipment and eligible borrower checkout options.
     */
    public function viewCheckoutOptions(User $user): bool
    {
        return Gate::forUser($user)->allows('access-staff');
    }

    /**
     * Determine whether the authenticated user can retrieve
     * all outstanding loans.
     */
    public function viewActiveLoans(User $user): bool
    {
        return Gate::forUser($user)->allows('access-staff');
    }

    /**
     * Determine whether the authenticated user can retrieve overdue loans.
     */
    public function viewOverdueLoans(User $user): bool
    {
        return Gate::forUser($user)->allows('access-staff');
    }

    /**
     * Determine whether the authenticated user can retrieve
     * outstanding loans for a specific borrower.
     */
    public function viewBorrowerLoans(User $user): bool
    {
        return Gate::forUser($user)->allows('access-staff');
    }

    /**
     * Determine whether the authenticated user can retrieve
     * historical loan information for a specific borrower.
     */
    public function viewBorrowerHistory(User $user): bool
    {
        return Gate::forUser($user)->allows('access-staff');
    }

    /**
     * Determine whether the authenticated user can perform
     * equipment checkout operations.
     *
     * Equipment availability and borrower eligibility must
     * additionally be verified during checkout processing.
     */
    public function checkout(User $user): bool
    {
        return Gate::forUser($user)->allows('access-staff');
    }

    /**
     * Determine whether the authenticated user can perform
     * equipment return operations.
     *
     * Active loan eligibility must additionally be verified
     * during return processing.
     */
    public function returnEquipment(User $user, Loan $loan): bool
    {
        return Gate::forUser($user)->allows('access-staff');
    }
}
