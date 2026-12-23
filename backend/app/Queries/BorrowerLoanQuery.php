<?php

namespace App\Queries;

use App\Models\Loan;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class BorrowerLoanQuery
{
    /**
     * Retrieve outstanding loans belonging exclusively to
     * the authenticated borrower.
     *
     * @return Collection<int, \stdClass>
     *
     * @throws AuthorizationException
     */
    public function outstandingForAuthenticatedBorrower(): Collection
    {
        // Resolve identity exclusively through the authenticated web guard.
        $user = Auth::guard('web')->user();

        // Require an established authenticated database account.
        if (! $user instanceof User
            || ! $user->exists
            || $user->getKey() === null) {
            throw new AuthorizationException(
                'An authenticated borrower account is required.'
            );
        }

        // Require an active borrower account.
        Gate::forUser($user)->authorize('viewMyLoans', Loan::class);

        // Enforce ownership through the authenticated user's
        // existing Eloquent relationship.
        return $user->loans()
            ->join(
                'equipment',
                'equipment.id',
                '=',
                'loans.equipment_id'
            )
            ->whereNull('loans.return_date')
            ->select([
                'equipment.name as item_name',
                'loans.checkout_date',
                'loans.due_date',
            ])
            ->selectRaw(
                "CASE
                    WHEN loans.due_date < CURDATE() THEN 'overdue'
                    ELSE 'active'
                END AS status"
            )
            ->orderBy('loans.due_date')
            ->toBase()
            ->get();
    }
}
