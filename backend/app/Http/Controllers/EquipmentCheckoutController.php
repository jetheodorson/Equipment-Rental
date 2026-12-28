<?php

namespace App\Http\Controllers;

use App\Http\Requests\EquipmentCheckoutRequest;
use App\Services\CheckoutException;
use App\Services\EquipmentCheckoutService;
use App\Services\SessionAuthenticationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

final class EquipmentCheckoutController extends Controller
{
    public function __construct(
        private readonly EquipmentCheckoutService $service,
        private readonly SessionAuthenticationService $sessions,
    ) {}

    public function options(EquipmentCheckoutRequest $request): JsonResponse
    {
        try {
            return response()->json($this->service->options())->header('Cache-Control', 'no-store');
        } catch (Throwable $error) {
            return $this->failure($error);
        }
    }

    public function store(EquipmentCheckoutRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            $this->service->checkout(
                $request->user('web'),
                $data['equipment_id'],
                $data['borrower_id'],
                $data['due_date']
            );

            return response()->json(['message' => 'Equipment checked out successfully!']);
        } catch (AuthenticationException) {
            $this->sessions->invalidateSession($request);

            return response()->json(['error' => 'Authentication required'], 401);
        } catch (AuthorizationException) {
            return response()->json(['message' => 'This action is unauthorized.'], 403);
        } catch (CheckoutException $error) {
            return response()->json(['error' => $error->getMessage()], $error->getCode());
        } catch (Throwable $error) {
            return $this->failure($error);
        }
    }

    private function failure(Throwable $error): JsonResponse
    {
        Log::error('Equipment checkout failed.', ['exception_type' => $error::class]);

        return response()->json(['error' => 'An internal server error occurred.'], 500);
    }
}
