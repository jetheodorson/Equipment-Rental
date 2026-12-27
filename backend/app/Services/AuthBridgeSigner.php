<?php

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

final class AuthBridgeSigner
{
    private const VERSION = 'v1';

    private const PROTOCOL = 'equipment-rental-bridge-v1';

    private const ALLOWED_METHODS = [
        'GET',
        'POST',
        'PUT',
        'PATCH',
        'DELETE',
    ];

    public function __construct(
        private readonly AuthBridgeConfiguration $configuration
    ) {}

    /**
     * Generate authenticated headers for an internal Express request.
     */
    public function headers(
        string $method,
        string $target,
        int $userId,
        string $body = ''
    ): array {
        $timestamp = now()->getTimestamp();
        $nonce = bin2hex(random_bytes(16));

        $signature = $this->sign(
            $method,
            $target,
            $userId,
            $timestamp,
            $nonce,
            $body
        );

        return [
            'X-Bridge-Version' => self::VERSION,
            'X-Bridge-User-Id' => (string) $userId,
            'X-Bridge-Timestamp' => (string) $timestamp,
            'X-Bridge-Nonce' => $nonce,
            'X-Bridge-Signature' => $signature,
        ];
    }

    /**
     * Sign the canonical request representation using HMAC-SHA256.
     *
     * Both backends must construct the exact same byte sequence.
     */
    public function sign(
        string $method,
        string $target,
        int $userId,
        int $timestamp,
        string $nonce,
        string $body = ''
    ): string {
        $this->configuration->validate();

        $this->validateRequest(
            $method,
            $target,
            $userId,
            $timestamp,
            $nonce
        );

        $secret = hex2bin(config('auth_bridge.secret'));

        if ($secret === false) {
            throw new RuntimeException(
                'Unable to decode authentication bridge secret.'
            );
        }

        $payload = implode("\n", [
            self::PROTOCOL,
            $method,
            $target,
            (string) $userId,
            (string) $timestamp,
            $nonce,
            hash('sha256', $body),
        ]);

        return hash_hmac('sha256', $payload, $secret);
    }

    /**
     * Reject invalid signing inputs before generating a signature.
     */
    private function validateRequest(
        string $method,
        string $target,
        int $userId,
        int $timestamp,
        string $nonce
    ): void {
        if (! in_array($method, self::ALLOWED_METHODS, true)) {
            throw new InvalidArgumentException(
                'Invalid authentication bridge HTTP method.'
            );
        }

        if (
            ! str_starts_with($target, '/')
            || str_starts_with($target, '//')
            || str_contains($target, '\\')
            || str_contains($target, '#')
            || preg_match('/[\x00-\x20\x7F]/', $target) !== 0
        ) {
            throw new InvalidArgumentException(
                'Invalid authentication bridge request target.'
            );
        }

        if ($userId <= 0) {
            throw new InvalidArgumentException(
                'Invalid authentication bridge user identifier.'
            );
        }

        if ($timestamp <= 0) {
            throw new InvalidArgumentException(
                'Invalid authentication bridge timestamp.'
            );
        }

        if (preg_match('/\A[a-f0-9]{32}\z/', $nonce) !== 1) {
            throw new InvalidArgumentException(
                'Invalid authentication bridge nonce.'
            );
        }
    }
}
