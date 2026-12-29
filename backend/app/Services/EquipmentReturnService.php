<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

final class EquipmentReturnService
{
    public function checkIn(User $actor, int $id, string $condition, ?string $notes): void
    {
        DB::transaction(function () use ($actor, $id, $condition, $notes): void {
            // Discover lock keys only. A concurrent return can invalidate this snapshot.
            $candidate = Loan::query()->whereNull('return_date')->find($id);
            if (! $candidate) {
                throw ReturnException::inactive();
            }

            // Follow checkout's lock order. Re-read the exact loan under lock after waiting.
            $equipment = $candidate->equipment()->lockForUpdate()->first();
            $accounts = User::query()->whereIn('id', [$actor->id, $candidate->borrower_id])
                ->orderBy('id')->lockForUpdate()->get(['id', 'role', 'is_active'])->keyBy('id');
            $current = $accounts->get($actor->id);
            if (! $current || ! $current->is_active) {
                throw new AuthenticationException();
            }

            $loan = Loan::query()->whereNull('return_date')->lockForUpdate()->find($id);
            if (! $loan) {
                throw ReturnException::inactive();
            }
            Gate::forUser($current)->authorize('returnEquipment', $loan);

            // Existing loans may outlive an account's eligibility for new checkouts.
            if (! $equipment || $equipment->id !== $loan->equipment_id
                || $candidate->borrower_id !== $loan->borrower_id || ! $accounts->has($loan->borrower_id)) {
                throw ReturnException::relationship();
            }

            // NOW() has one value throughout this statement, including the chronology guard.
            $closed = Loan::query()->whereKey($id)->whereNull('return_date')
                ->whereRaw('checkout_date <= NOW()')->update([
                    'return_date' => DB::raw('NOW()'),
                    'return_condition' => $condition,
                    'return_condition_notes' => $notes,
                ]);
            if ($closed !== 1) {
                throw ReturnException::chronology();
            }

            $equipment->status = in_array($condition, ['poor', 'damaged', 'missing_parts'], true)
                ? 'maintenance' : 'available';
            if (! in_array($condition, ['working', 'missing_parts'], true)) {
                $equipment->equipment_condition = $condition;
            }
            if (! $equipment->save()) {
                throw new RuntimeException('Equipment update failed.');
            }
        }, 3);
    }
}
