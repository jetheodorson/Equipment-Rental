<?php

namespace App\Queries;

use App\Models\Equipment;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class StaffLoanQuery
{
    // Pin the legacy loan row shape. Future schema additions stay private.
    private const DETAILS = [
        'loans.id', 'loans.borrower_id', 'loans.equipment_id',
        'loans.checkout_date', 'loans.due_date', 'loans.return_date',
        'loans.return_condition', 'loans.active_equipment_id',
        'loans.created_at', 'loans.updated_at', 'loans.return_condition_notes',
    ];

    private function withEquipment(): Builder
    {
        $equipment = (new Loan)->equipment();

        return Loan::query()->join(
            $equipment->getRelated()->getTable(),
            $equipment->getQualifiedOwnerKeyName(),
            '=',
            $equipment->getQualifiedForeignKeyName()
        );
    }

    public function listing(bool $activeOnly = false): Collection
    {
        $borrower = (new Loan)->borrower();
        $query = $this->withEquipment()->join(
            $borrower->getRelated()->getTable(),
            $borrower->getQualifiedOwnerKeyName(),
            '=',
            $borrower->getQualifiedForeignKeyName()
        );

        if ($activeOnly) {
            $query->whereNull('loans.return_date');
        }

        // Keep MySQL date strings and numeric dashboard flags in a single snapshot.
        return $query->select([
            'loans.id', 'loans.borrower_id', 'loans.equipment_id',
            'loans.checkout_date', 'loans.due_date', 'loans.return_date',
            'equipment.name as equipment_name', 'equipment.asset_tag',
            'users.name as borrower_name', 'users.email as borrower_email',
        ])->selectRaw(
            "(loans.return_date IS NULL AND loans.due_date < CURDATE()) AS is_overdue,
             (loans.return_date IS NULL AND loans.due_date BETWEEN CURDATE()
                AND DATE_ADD(CURDATE(), INTERVAL (6 - WEEKDAY(CURDATE())) DAY)) AS due_this_week,
             CASE
                WHEN loans.return_date IS NOT NULL THEN 'returned'
                WHEN loans.due_date < CURDATE() THEN 'overdue'
                ELSE 'active'
             END AS status"
        )->orderBy('loans.checkout_date')->orderBy('loans.id')->toBase()->get();
    }

    public function overdue(): Collection
    {
        return $this->withEquipment()
            ->whereNull('loans.return_date')
            ->whereRaw('loans.due_date < CURDATE()')
            ->select([...self::DETAILS, 'equipment.name as equipment_name'])
            ->selectRaw('DATEDIFF(CURDATE(), loans.due_date) AS days_overdue')
            ->orderByDesc('days_overdue')->orderBy('loans.id')->toBase()->get();
    }

    public function forEquipment(Equipment $item): Collection
    {
        $loans = $item->loans();
        $borrower = $loans->getRelated()->borrower();

        // Include former borrowers. Only the current name belongs in the history response.
        return $loans->join(
            $borrower->getRelated()->getTable(),
            $borrower->getQualifiedOwnerKeyName(),
            '=',
            $borrower->getQualifiedForeignKeyName()
        )->select([
            'loans.id', 'loans.equipment_id', 'loans.borrower_id',
            'users.name as borrower_name', 'loans.checkout_date', 'loans.due_date',
            'loans.return_date', 'loans.return_condition',
        ])->selectRaw(
            "CASE WHEN loans.return_date IS NULL THEN 'active' ELSE 'returned' END AS status"
        )->orderByDesc('loans.checkout_date')->orderByDesc('loans.id')->toBase()->get();
    }

    public function forBorrower(string $id, bool $history = false): ?Collection
    {
        // The path is a positive decimal. Reject overflow before integer coercion.
        if ($id > 2147483647) {
            return null;
        }

        // A deactivated or reassigned account still owns its historical records.
        $user = User::query()->find((int) $id, ['id']);
        if ($user === null) {
            return null;
        }

        $loans = $user->loans()->select(self::DETAILS);
        if ($history) {
            $loans->orderByDesc('loans.checkout_date')->orderByDesc('loans.id');
        } else {
            $loans->whereNotNull('loans.active_equipment_id')->orderBy('loans.id');
        }

        return $loans->toBase()->get();
    }
}
