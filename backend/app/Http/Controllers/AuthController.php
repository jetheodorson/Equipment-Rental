<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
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
