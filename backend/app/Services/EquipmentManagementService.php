<?php

namespace App\Services;

use App\Models\Equipment;
use DomainException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class EquipmentManagementService
{
    /**
     * Create an equipment record using validated and normalized
     * equipment attributes.
     *
     * @param array<string, mixed> $data
     *
     * @throws RuntimeException
     */
    public function create(array $data): Equipment
    {
        return DB::transaction(function () use ($data): Equipment {
            $equipment = new Equipment();

            $equipment->fill([
                'name' => $data['name'],
                'asset_tag' => $data['asset_tag'],
                'description' => $data['description'] ?? null,
                'location' => $data['location'] ?? null,
                'equipment_condition' => $data['equipment_condition'] ?? 'good',
            ]);

            // Status is intentionally excluded from mass assignment.
            // Assign only the validated value or the creation default.
            $equipment->status = $data['status'] ?? 'available';

            if (! $equipment->save()) {
                throw new RuntimeException(
                    'Failed to add equipment'
                );
            }

            return $equipment;
        }, 3);
    }

    /**
     * Update an existing equipment record while protecting
     * active loans and concurrent equipment operations.
     *
     * @param array<string, mixed> $data
     *
     * @throws DomainException
     * @throws RuntimeException
     */
    public function update(int $id, array $data): Equipment
    {
        return DB::transaction(function () use ($id, $data): Equipment {
            // Lock the equipment record before evaluating its current
            // status or applying modifications.
            $equipment = Equipment::query()
                ->lockForUpdate()
                ->findOrFail($id);

            $preserveStatus = $data['preserve_status'] ?? false;

            // Prevent explicit status changes that conflict with
            // an existing active equipment loan.
            if (
                ! $preserveStatus
                && $data['status'] !== $equipment->status
                && $data['status'] !== 'checked_out'
                && $equipment->loans()
                    ->whereNotNull('active_equipment_id')
                    ->exists()
            ) {
                throw new DomainException(
                    'Equipment status cannot be changed while an active loan exists.'
                );
            }

            // Update only permitted equipment attributes.
            $equipment->fill([
                'name' => $data['name'],
                'asset_tag' => $data['asset_tag'],
                'description' => $data['description'],
                'location' => $data['location'],
                'equipment_condition' => $data['equipment_condition'],
            ]);

            // Leave the stored status untouched when React submits
            // an unrelated equipment modification.
            if (! $preserveStatus) {
                $equipment->status = $data['status'];
            }

            if (! $equipment->save()) {
                throw new RuntimeException(
                    'Failed to update equipment'
                );
            }

            return $equipment;
        }, 3);
    }

    /**
     * Delete equipment only when no associated loan history exists.
     *
     * Preserve active and completed loan records while preventing
     * concurrent checkout operations from invalidating the check.
     *
     * @throws DomainException
     * @throws RuntimeException
     */
    public function delete(int $id): void
    {
        DB::transaction(function () use ($id): void {
            // Lock the equipment record before evaluating its
            // associated loan history.
            $equipment = Equipment::query()
                ->lockForUpdate()
                ->findOrFail($id);

            // Both active and completed loans prevent deletion.
            if ($equipment->loans()->exists()) {
                throw new DomainException(
                    'Equipment has related records and cannot be deleted'
                );
            }

            // MySQL foreign key restrictions provide an additional
            // database-level safeguard against related records.
            if ($equipment->delete() !== true) {
                throw new RuntimeException(
                    'Failed to delete equipment'
                );
            }
        }, 3);
    }
}
