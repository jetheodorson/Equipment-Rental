<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    /**
     * Authenticate an active user and establish a new session.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();

        // Restrict authentication to active accounts.
        $credentials['is_active'] = 1;

        $guard = Auth::guard('web');

        if (! $guard->attempt($credentials)) {
            return response()->json([
                'error' => 'Invalid email or password',
            ], 401);
        }

        // Regenerate the session identifier to prevent session fixation.
        $request->session()->regenerate();

        /** @var User $user */
        $user = $guard->user();

        return response()->json([
            'message' => 'Login successful',
            'user' => $this->userResponse($user),
        ], 200);
    }

    /**
     * Terminate the authenticated session and regenerate the CSRF token.
     */
    public function logout(Request $request): JsonResponse
    {
        $this->invalidateSession($request);

        return response()->json([
            'message' => 'Logged out successfully',
        ], 200);
    }

    /**
     * Retrieve the currently authenticated user and revoke stale sessions.
     */
    public function session(Request $request): JsonResponse
    {
        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');

        $hasAuthenticationKey = $request->session()->exists(
            $guard->getName()
        );

        /** @var User|null $user */
        $user = $guard->user();

        // Revoke sessions associated with deleted or inactive accounts.
        if (($hasAuthenticationKey && $user === null)
            || ($user !== null && ! $user->is_active)) {
            $this->invalidateSession($request);

            $user = null;
        }

        return response()->json([
            'loggedIn' => $user !== null,
            'user' => $user !== null
                ? $this->userResponse($user)
                : null,
        ], 200)->header('Cache-Control', 'no-store');
    }

    /**
     * Remove authentication data and invalidate the existing session.
     */
    private function invalidateSession(Request $request): void
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();
    }

    /**
     * Return only approved user attributes in authentication responses.
     *
     * @return array<string, mixed>
     */
    private function userResponse(User $user): array
    {
        return $user->only([
            'id',
            'name',
            'email',
            'role',
        ]);
    }
}
