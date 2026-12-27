<?php

namespace App\Http\Controllers;

use App\Http\Requests\EquipmentManagementRequest;
use App\Models\Equipment;
use App\Services\EquipmentManagementService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

final class EquipmentController extends Controller
{

    public function __construct(
        private readonly EquipmentManagementService $equipmentManagement
    ) {}

    /**
     * Retrieve equipment inventory for authorized application users.
     *
     * Preserve the existing React inventory response structure while
     * accounting for active loans without exposing loan information.
     */
    public function index(Request $request): JsonResponse
    {
        // Enforce the existing equipment inventory authorization policy.
        Gate::authorize('viewAny', Equipment::class);

        // Inventory retrieval does not support method overrides
        // or server-side query parameters.
        if (
            $request->getRealMethod() !== $request->method()
            || $request->getRealMethod() !== 'GET'
            || $request->query->count() !== 0
        ) {
            return response()->json([
                'error' => 'Unsupported resource request.',
            ], 400);
        }

        // Inventory retrieval does not accept request bodies.
        if ($request->getContent() !== '') {
            return response()->json([
                'error' => 'Unexpected request body.',
            ], 400);
        }

        try {
            /** @var Collection<int, Equipment> $equipment */
            $equipment = Equipment::query()
                ->select([
                    'id',
                    'name',
                    'asset_tag',
                    'description',
                    'location',
                    'status',
                    'equipment_condition',
                    'created_at',
                    'updated_at',
                ])
                ->withExists([
                    'loans as has_active_loan' => static function (
                        Builder $query
                    ): void {
                        $query->whereNotNull('active_equipment_id');
                    },
                ])
                ->orderByDesc('id')
                ->get();

            return response()->json(
                $equipment->map(
                    fn (Equipment $item): array => $this->inventoryItem($item)
                )
            );
        } catch (QueryException $exception) {
            report($exception);

            return response()->json([
                'error' => 'Failed to retrieve equipment',
            ], 500);
        }
    }

    /**
     * Create equipment for authorized Lab Staff and Department Leads.
     *
     * Preserve the existing equipment creation response structure,
     * duplicate asset tag handling, and HTTP status codes.
     */
    public function store(EquipmentManagementRequest $request): JsonResponse
    {
        // Enforce equipment creation authorization.
        Gate::authorize('create', Equipment::class);

        try {
            $equipment = $this->equipmentManagement->create(
                $request->equipmentData()
            );

            return response()->json([
                'message' => 'Equipment added successfully',
                'equipmentId' => $equipment->id,
            ], 201);
        } catch (QueryException $exception) {
            // MySQL duplicate entry violation.
            if (($exception->errorInfo[1] ?? null) === 1062) {
                return response()->json([
                    'error' => 'Asset tag already exists',
                ], 409);
            }

            report($exception);

            return response()->json([
                'error' => 'Failed to add equipment',
            ], 500);
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json([
                'error' => 'Failed to add equipment',
            ], 500);
        }
    }

    /**
     * Update equipment for authorized Lab Staff and Department Leads.
     *
     * Preserve existing API responses while enforcing equipment
     * authorization, active loan restrictions, and database integrity.
     */
    public function update(
        EquipmentManagementRequest $request,
        int $id
    ): JsonResponse {
        try {
            // Retrieve the equipment record for policy authorization.
            $equipment = Equipment::query()->findOrFail($id);

            Gate::authorize('update', $equipment);

            // The service retrieves and locks the current database
            // record before applying validated modifications.
            $this->equipmentManagement->update(
                $id,
                $request->equipmentData()
            );

            return response()->json([
                'message' => 'Equipment updated successfully',
            ]);
        } catch (ModelNotFoundException $exception) {
            return response()->json([
                'error' => 'Equipment not found',
            ], 404);
        } catch (DomainException $exception) {
            // Reject status changes that conflict with active loans.
            return response()->json([
                'error' => $exception->getMessage(),
            ], 409);
        } catch (QueryException $exception) {
            // MySQL duplicate entry violation.
            if (($exception->errorInfo[1] ?? null) === 1062) {
                return response()->json([
                    'error' => 'Asset tag already exists',
                ], 409);
            }

            report($exception);

            return response()->json([
                'error' => 'Failed to update equipment',
            ], 500);
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json([
                'error' => 'Failed to update equipment',
            ], 500);
        }
    }

    /**
     * Delete equipment for authorized Lab Staff and Department Leads.
     *
     * Preserve active and historical loan records while maintaining
     * existing equipment deletion responses and database integrity.
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            // Retrieve the equipment record for policy authorization.
            $equipment = Equipment::query()->findOrFail($id);

            Gate::authorize('delete', $equipment);

            // The service locks the equipment record and verifies
            // that no associated loan history exists.
            $this->equipmentManagement->delete($id);

            return response()->json([
                'message' => 'Equipment deleted successfully',
            ]);
        } catch (ModelNotFoundException $exception) {
            return response()->json([
                'error' => 'Equipment not found',
            ], 404);
        } catch (DomainException $exception) {
            return response()->json([
                'error' => $exception->getMessage(),
            ], 409);
        } catch (QueryException $exception) {
            // MySQL foreign key restriction violation.
            if (($exception->errorInfo[1] ?? null) === 1451) {
                return response()->json([
                    'error' => 'Equipment has related records and cannot be deleted',
                ], 409);
            }

            report($exception);

            return response()->json([
                'error' => 'Failed to delete equipment',
            ], 500);
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json([
                'error' => 'Failed to delete equipment',
            ], 500);
        }
    }

    /**
     * Build the existing equipment API response without exposing
     * internal availability calculations or related loan records.
     *
     * @return array<string, int|string|null>
     */
    private function inventoryItem(Equipment $item): array
    {
        $status = $item->status;

        // An active loan prevents checkout even when the stored
        // equipment status incorrectly indicates availability.
        if ($status === 'available' && $item->has_active_loan) {
            $status = 'checked_out';
        }

        return [
            'id' => $item->id,
            'name' => $item->name,
            'asset_tag' => $item->asset_tag,
            'description' => $item->description,
            'location' => $item->location,
            'status' => $status,
            'equipment_condition' => $item->equipment_condition,
            'created_at' => $item->getRawOriginal('created_at'),
            'updated_at' => $item->getRawOriginal('updated_at'),
        ];
    }
}
