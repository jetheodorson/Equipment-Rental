<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class EquipmentController extends Controller
{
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
