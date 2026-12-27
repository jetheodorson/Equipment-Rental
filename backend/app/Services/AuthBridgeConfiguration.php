<?php

namespace App\Services;

use RuntimeException;

final class AuthBridgeConfiguration
{
    /**
     * Determine whether the authentication bridge is explicitly enabled.
     */
    public function isEnabled(): bool
    {
        return config('auth_bridge.enabled') === true;
    }

    /**
     * Validate all required configuration before forwarding requests.
     */
    public function validate(): void
    {
        if (! $this->isEnabled()) {
            throw new RuntimeException(
                'Authentication bridge is disabled.'
            );
        }

        $this->validateUrl();
        $this->validateSecret();
        $this->validateTimeouts();
    }

    /**
     * Restrict forwarding to the approved internal Express service.
     */
    private function validateUrl(): void
    {
        $url = config('auth_bridge.url');

        if ($url !== 'http://app:3000') {
            throw new RuntimeException(
                'Invalid authentication bridge destination.'
            );
        }
    }

    /**
     * Require a dedicated 256-bit hexadecimal secret.
     */
    private function validateSecret(): void
    {
        $secret = config('auth_bridge.secret');

        if (
            ! is_string($secret)
            || preg_match('/\A[a-fA-F0-9]{64}\z/', $secret) !== 1
        ) {
            throw new RuntimeException(
                'Invalid authentication bridge secret.'
            );
        }
    }

    /**
     * Ensure connection and request timeouts remain bounded.
     */
    private function validateTimeouts(): void
    {
        $connectTimeout = config('auth_bridge.connect_timeout');
        $timeout = config('auth_bridge.timeout');

        if (
            ! is_int($connectTimeout)
            || ! is_int($timeout)
            || $connectTimeout < 1
            || $connectTimeout > 10
            || $timeout < $connectTimeout
            || $timeout > 30
        ) {
            throw new RuntimeException(
                'Invalid authentication bridge timeout configuration.'
            );
        }
    }
}
