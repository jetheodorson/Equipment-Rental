<?php

namespace App\Services;

use App\Enums\UserRole;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use JsonException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final class AuthBridgeForwarder
{
    public function __construct(
        private readonly AuthBridgeConfiguration $configuration,
        private readonly AuthBridgeEndpoint $endpoint,
        private readonly AuthBridgeSigner $signer,
        private readonly SessionAuthenticationService $sessionAuthentication
    ) {}

    /**
     * Forward an authenticated Laravel request to an approved
     * transitional Express resource endpoint.
     */
    public function forward(Request $request, string $target): Response
    {
        if (! $this->configuration->isEnabled()) {
            return response()->json([
                'error' => 'Authentication bridge unavailable.',
            ], 503);
        }

        // Require an authenticated Laravel session.
        if (! $request->hasSession()) {
            return response()->json([
                'error' => 'Authentication required',
            ], 401);
        }

        $user = $this->sessionAuthentication
            ->authenticatedUser($request);

        if ($user === null) {
            return response()->json([
                'error' => 'Authentication required',
            ], 401);
        }

        // Reject unrecognized application roles.
        if (
            ! is_string($user->role)
            || UserRole::tryFrom($user->role) === null
        ) {
            return response()->json([
                'error' => 'Unrecognized role',
            ], 403);
        }

        $method = $request->getRealMethod();

        // Reject HTTP method overrides and unsupported destinations.
        if (
            $method !== $request->method()
            || ! $this->endpoint->isAllowed($method, $target)
            || $request->query->count() !== 0
        ) {
            return response()->json([
                'error' => 'Unsupported resource request.',
            ], 400);
        }

        $body = $request->getContent();

        // Existing resource reads do not accept request bodies.
        if ($method === 'GET' && $body !== '') {
            return response()->json([
                'error' => 'Unexpected request body.',
            ], 400);
        }

        // Require JSON when forwarding request payloads.
        if ($body !== '') {
            if (! $request->isJson()) {
                return response()->json([
                    'error' => 'Unsupported content type.',
                ], 415);
            }

            try {
                json_decode($body, false, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                return response()->json([
                    'error' => 'Invalid JSON request.',
                ], 400);
            }
        }

        try {
            // Configuration validation occurs during signing.
            $headers = $this->signer->headers(
                $method,
                $target,
                (int) $user->getKey(),
                $body
            );

            // Construct a new internal request without copying
            // browser cookies or incoming authentication headers.
            $client = Http::acceptJson()
                ->withHeaders($headers)
                ->withoutRedirecting()
                ->connectTimeout(config('auth_bridge.connect_timeout'))
                ->timeout(config('auth_bridge.timeout'));

            // Preserve the exact bytes used during signature generation.
            if ($body !== '') {
                $client->withBody($body, 'application/json');
            }

            $response = $client->send(
                $method,
                config('auth_bridge.url').$target
            );
        } catch (ConnectionException) {
            return response()->json([
                'error' => 'Resource service unavailable.',
            ], 503);
        } catch (RuntimeException) {
            return response()->json([
                'error' => 'Authentication bridge unavailable.',
            ], 503);
        }

        // Never follow or relay internal redirects.
        if ($response->redirect()) {
            return response()->json([
                'error' => 'Unexpected resource service response.',
            ], 502);
        }

        // Prevent internal server diagnostics from reaching React.
        if ($response->serverError()) {
            return response()->json([
                'error' => 'Resource service unavailable.',
            ], 502);
        }

        if ($response->status() === 204) {
            return response()->noContent();
        }

        // Accept only valid JSON responses from Express.
        try {
            $data = json_decode(
                $response->body(),
                false,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException) {
            return response()->json([
                'error' => 'Invalid resource service response.',
            ], 502);
        }

        // Preserve resource response data and HTTP status without
        // forwarding internal cookies or unrelated response headers.
        return response()->json($data, $response->status());
    }
}
