<?php

namespace App\Http\Controllers;

use App\Http\Requests\UserManagementRequest;
use App\Models\User;
use App\Services\SessionAuthenticationService;
use App\Services\UserManagementService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Throwable;

final class UserController extends Controller
{
    public function __construct(
        private readonly UserManagementService $accounts,
        private readonly SessionAuthenticationService $sessions,
    ) {}

    public function index(UserManagementRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        try {
            $users = User::query()
                ->select(['id', 'name', 'email', 'role', 'is_active', 'created_at'])
                ->orderByDesc('id')
                ->get()
                ->map(static fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'is_active' => (int) $user->is_active,
                    'created_at' => $user->getRawOriginal('created_at'),
                ]);

            return response()->json($users)->header('Cache-Control', 'no-store');
        } catch (Throwable $error) {
            return $this->failure($error, 'Failed to retrieve users');
        }
    }

    public function store(UserManagementRequest $request): JsonResponse
    {
        return $this->write($request, 'Internal server error', function () use ($request) {
            $id = $this->accounts->create($request->user('web'), $request->validated());

            return response()->json([
                'message' => 'User created successfully',
                'userId' => $id,
            ], 201);
        });
    }

    public function update(UserManagementRequest $request, string $id): JsonResponse
    {
        return $this->write($request, 'Failed to update user', function () use ($request, $id) {
            $actor = $request->user('web');
            $data = $request->validated();
            $this->accounts->update($actor, $this->accountId($id), $data);

            if ($actor->id === (int) $id && ! $data['is_active']) {
                $this->sessions->invalidateSession($request);
            }

            return response()->json(['message' => 'User updated successfully']);
        });
    }

    public function destroy(UserManagementRequest $request, string $id): JsonResponse
    {
        return $this->write($request, 'Failed to delete user', function () use ($request, $id) {
            $this->accounts->delete($request->user('web'), $this->accountId($id));

            return response()->json(['message' => 'User deleted successfully']);
        });
    }

    private function accountId(string $id): int
    {
        // Never coerce an oversized decimal into a different account ID.
        if (strlen($id) > 10 || (int) $id > 2147483647) {
            throw new ModelNotFoundException();
        }

        return (int) $id;
    }

    private function write(UserManagementRequest $request, string $failure, callable $operation): JsonResponse
    {
        try {
            return $operation();
        } catch (AuthenticationException) {
            $this->sessions->invalidateSession($request);

            return response()->json(['error' => 'Authentication required'], 401);
        } catch (AuthorizationException $error) {
            return response()->json(['error' => $error->getMessage()], 403);
        } catch (ModelNotFoundException) {
            return response()->json(['error' => 'User not found'], 404);
        } catch (DomainException $error) {
            if ($error->getMessage() === UserManagementService::HISTORY_CONFLICT) {
                return $this->historyConflict();
            }

            return $this->failure($error, $failure);
        } catch (QueryException $error) {
            return match ($error->errorInfo[1] ?? null) {
                1062 => response()->json(['error' => 'Email already exists'], 409),
                1451 => $this->historyConflict(),
                default => $this->failure($error, $failure),
            };
        } catch (Throwable $error) {
            return $this->failure($error, $failure);
        }
    }

    private function historyConflict(): JsonResponse
    {
        return response()->json(['error' => UserManagementService::HISTORY_CONFLICT], 409);
    }

    private function failure(Throwable $error, string $message): JsonResponse
    {
        // QueryException messages can contain email addresses and password hashes.
        Log::error($message, ['exception_type' => $error::class]);

        return response()->json(['error' => $message], 500);
    }
}
