<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SessionAuthenticationService
{
    /**
     * Retrieve the authenticated user and revoke stale sessions.
     */
    public function authenticatedUser(Request $request): ?User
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

            return null;
        }

        return $user;
    }

    /**
     * Remove authentication data and invalidate the existing session.
     */
    public function invalidateSession(Request $request): void
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();
    }
}
