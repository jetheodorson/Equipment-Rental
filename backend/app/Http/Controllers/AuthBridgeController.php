<?php

namespace App\Http\Controllers;

use App\Services\AuthBridgeForwarder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AuthBridgeController extends Controller
{
    public function __construct(
        private readonly AuthBridgeForwarder $forwarder
    ) {}

    /**
     * Forward an explicitly registered Laravel resource endpoint
     * to its corresponding transitional Express endpoint.
     *
     * Authentication and role authorization are enforced through
     * Laravel route middleware before reaching this controller.
     */
    public function __invoke(Request $request): Response
    {
        $path = $request->getPathInfo();

        // Require the expected Laravel API prefix.
        if (! str_starts_with($path, '/api/')) {
            return response()->json([
                'error' => 'Unsupported resource request.',
            ], 400);
        }

        // Remove only the Laravel API prefix.
        $target = substr($path, 4);

        return $this->forwarder->forward($request, $target);
    }
}
