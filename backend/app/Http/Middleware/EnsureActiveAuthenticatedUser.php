<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Services\SessionAuthenticationService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAuthenticatedUser
{
    public function __construct(
        private readonly SessionAuthenticationService $sessionAuthentication
    ) {}

    /**
     * Require an active authenticated account with a recognized role.
     *
     * @param Closure(Request): Response $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Reject requests without session support.
        if (! $request->hasSession()) {
            return response()->json([
                'error' => 'Authentication required',
            ], 401);
        }

        $user = $this->sessionAuthentication->authenticatedUser($request);

        // Reject unauthenticated, deleted, and inactive accounts.
        if ($user === null) {
            return response()->json([
                'error' => 'Authentication required',
            ], 401);
        }

        // Reject unrecognized roles before resource authorization.
        if (! is_string($user->role)
            || UserRole::tryFrom($user->role) === null) {
            return response()->json([
                'error' => 'Unrecognized role',
            ], 403);
        }

        return $next($request);
    }
}
