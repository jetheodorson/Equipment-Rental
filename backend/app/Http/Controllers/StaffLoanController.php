<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Queries\StaffLoanQuery;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

final class StaffLoanController extends Controller
{
    public function __construct(private readonly StaffLoanQuery $loans) {}

    public function index(Request $request): JsonResponse
    {
        return $this->read($request, fn () => $this->loans->listing());
    }

    public function active(Request $request): JsonResponse
    {
        return $this->read($request, fn () => $this->loans->listing(activeOnly: true));
    }

    public function overdue(Request $request): JsonResponse
    {
        return $this->read($request, fn () => $this->loans->overdue());
    }

    public function borrower(Request $request, string $borrowerId): JsonResponse
    {
        return $this->read($request, fn () => $this->loans->forBorrower($borrowerId));
    }

    public function history(Request $request, string $borrowerId): JsonResponse
    {
        return $this->read($request, fn () => $this->loans->forBorrower($borrowerId, history: true));
    }

    public function equipmentHistory(Request $request, string $id): JsonResponse
    {
        return $this->read($request, function () use ($id) {
            // The route requires a positive decimal. Check the signed INT limit before casting.
            if ($id > 2147483647) {
                return null;
            }

            $item = Equipment::query()->find((int) $id, ['id']);
            if ($item === null) {
                return null;
            }

            Gate::authorize('viewHistory', $item);

            return $this->loans->forEquipment($item);
        }, 'Equipment not found.');
    }

    private function read(
        Request $request,
        Closure $lookup,
        string $missingMessage = 'User not found.'
    ): JsonResponse {
        // The SPA filters and sorts locally. Keep the former bridge input contract.
        if ($request->getRealMethod() !== 'GET' || $request->query->count() !== 0) {
            return response()->json(['error' => 'Unsupported resource request.'], 400);
        }

        if ($request->getContent() !== '') {
            return response()->json(['error' => 'Unexpected request body.'], 400);
        }

        try {
            $rows = $lookup();
        } catch (QueryException $error) {
            Log::error('Staff loan lookup failed.', ['exception_type' => $error::class]);

            return response()->json(['error' => 'An internal server error occurred.'], 500);
        }

        if ($rows === null) {
            return response()->json(['error' => $missingMessage], 404);
        }

        return response()->json($rows)->header('Cache-Control', 'private, no-store');
    }
}
