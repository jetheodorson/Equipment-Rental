<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use JsonException;
use Symfony\Component\HttpFoundation\Response;

final class ValidateEquipmentManagementRequest
{
    /**
     * Preserve existing equipment management request protections
     * when processing native Laravel resource requests.
     *
     * @param Closure(Request): Response $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $method = $request->getRealMethod();

        // Reject HTTP method overrides, unsupported methods,
        // and unexpected query parameters.
        if (
            $method !== $request->method()
            || ! in_array($method, ['POST', 'PUT', 'DELETE'], true)
            || $request->query->count() !== 0
        ) {
            return response()->json([
                'error' => 'Unsupported resource request.',
            ], 400);
        }

        $body = $request->getContent();

        // Empty request bodies remain supported for deletion.
        // Form Requests validate required creation and update fields.
        if ($body === '') {
            return $next($request);
        }

        // Require JSON for nonempty request bodies.
        if (! $request->isJson()) {
            return response()->json([
                'error' => 'Unsupported content type.',
            ], 415);
        }

        // Reject malformed JSON before field-level validation.
        try {
            json_decode($body, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return response()->json([
                'error' => 'Invalid JSON request.',
            ], 400);
        }

        return $next($request);
    }
}
