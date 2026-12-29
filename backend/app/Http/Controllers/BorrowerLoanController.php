<?php

namespace App\Http\Controllers;

use App\Queries\BorrowerLoanQuery;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class BorrowerLoanController extends Controller
{
    public function __invoke(Request $request, BorrowerLoanQuery $query): JsonResponse
    {
        // Preserve the original read contract. No identity, filters or overrides.
        if ($request->getRealMethod() !== 'GET' || $request->query->count() !== 0) {
            return response()->json(['error' => 'Unsupported resource request.'], 400);
        }

        if ($request->getContent() !== '') {
            return response()->json(['error' => 'Unexpected request body.'], 400);
        }

        try {
            $loans = $query->outstandingForAuthenticatedBorrower();
        } catch (QueryException $error) {
            Log::error('Borrower loan lookup failed.', ['exception_type' => $error::class]);

            return response()->json(['error' => 'Failed to fetch loans'], 500);
        }

        $data = ['loans' => $loans];
        if ($loans->isEmpty()) {
            $data['message'] = 'You currently have no active loans.';
        }

        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }
}
