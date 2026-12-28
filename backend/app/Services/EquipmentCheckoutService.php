<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Equipment;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

final class EquipmentCheckoutService
{
    public function options(): array
    {
        $dates = DB::selectOne(
            'SELECT CURDATE() AS today, DATE_ADD(CURDATE(), INTERVAL 14 DAY) AS default_due_date'
        );

        return [
            'equipment' => Equipment::query()
                ->where('status', 'available')
                ->whereDoesntHave('loans', fn ($query) => $query->whereNull('return_date'))
                ->orderBy('name')->orderBy('asset_tag')
                ->get(['id', 'name', 'asset_tag']),
            'borrowers' => User::query()
                ->where('role', UserRole::Borrower->value)->where('is_active', true)
                ->orderBy('name')->orderBy('email')
                ->get(['id', 'name', 'email']),
            'today' => $dates->today,
            'default_due_date' => $dates->default_due_date,
        ];
    }

    public function checkout(User $actor, int $equipmentId, int $borrowerId, string $dueDate): void
    {
        $this->checkDate($dueDate);

        DB::transaction(function () use ($actor, $equipmentId, $borrowerId, $dueDate): void {
            // Serialize with equipment edits and the original Express checkout path.
            $equipment = Equipment::query()->lockForUpdate()->find($equipmentId);
            $accounts = User::query()->whereIn('id', [$actor->id, $borrowerId])
                ->orderBy('id')->lockForUpdate()->get(['id', 'role', 'is_active'])->keyBy('id');

            $current = $accounts->get($actor->id);
            if (! $current || ! $current->is_active) {
                throw new AuthenticationException();
            }
            Gate::forUser($current)->authorize('checkout', Loan::class);

            if (! $equipment) {
                throw CheckoutException::missingEquipment();
            }
            if ($equipment->status !== 'available'
                || $equipment->loans()->whereNull('return_date')->exists()) {
                throw CheckoutException::unavailable();
            }

            $borrower = $accounts->get($borrowerId);
            if (! $borrower) {
                throw CheckoutException::missingBorrower();
            }
            if (! $borrower->is_active || $borrower->role !== UserRole::Borrower->value) {
                throw CheckoutException::ineligible();
            }

            // The database day may have changed while waiting for locks.
            $this->checkDate($dueDate);
            $loan = new Loan();
            $loan->borrower()->associate($borrower);
            $loan->equipment()->associate($equipment);
            $loan->due_date = $dueDate;

            // MySQL assigns checkout_date, timestamps and active_equipment_id.
            try {
                if (! $loan->save()) {
                    throw new RuntimeException('Loan creation failed.');
                }
            } catch (QueryException $error) {
                throw $this->loanFailure($error);
            }

            $equipment->status = 'checked_out';
            if (! $equipment->save()) {
                throw new RuntimeException('Equipment update failed.');
            }
        }, 3);
    }

    private function checkDate(string $dueDate): void
    {
        if ($dueDate < DB::selectOne('SELECT CURDATE() AS today', [], false)->today) {
            throw CheckoutException::pastDate();
        }
    }

    private function loanFailure(QueryException $error): QueryException|CheckoutException
    {
        $code = (int) ($error->errorInfo[1] ?? 0);
        $detail = $error->errorInfo[2] ?? '';

        return match (true) {
            $code === 1062 && str_contains($detail, 'uq_loans_active_equipment') => CheckoutException::unavailable(),
            $code === 3819 && str_contains($detail, 'chk_loans_due_date') => CheckoutException::pastDate(),
            $code === 1452 && str_contains($detail, 'fk_loans_borrower') => CheckoutException::missingBorrower(),
            $code === 1452 && str_contains($detail, 'fk_loans_equipment') => CheckoutException::missingEquipment(),
            default => $error,
        };
    }
}
