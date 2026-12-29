<?php

namespace App\Http\Controllers;

use App\Http\Requests\EquipmentReturnRequest;
use App\Services\ReturnException;
use App\Services\EquipmentReturnService;
use App\Services\SessionAuthenticationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

final class EquipmentReturnController extends Controller
{
    public function __construct(
        private readonly EquipmentReturnService $service,
        private readonly SessionAuthenticationService $sessions,
    ) {}

    public function __invoke(EquipmentReturnRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            $this->service->checkIn(
                $request->user('web'),
                (int) $data['id'],
                $data['condition'],
                $data['conditionNotes']
            );

            return response()->json(['message' => 'Equipment returned successfully!']);
        } catch (AuthenticationException) {
            $this->sessions->invalidateSession($request);

            return response()->json(['error' => 'Authentication required'], 401);
        } catch (AuthorizationException) {
            return response()->json(['message' => 'This action is unauthorized.'], 403);
        } catch (ReturnException $error) {
            return response()->json(['error' => $error->getMessage()], $error->getCode());
        } catch (Throwable $error) {
            Log::error('Equipment return failed.', ['exception_type' => $error::class]);

            return response()->json(['error' => 'An internal server error occurred.'], 500);
        }
    }
}
