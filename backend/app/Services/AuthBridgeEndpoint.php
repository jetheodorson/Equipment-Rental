<?php

namespace App\Services;

use InvalidArgumentException;

class AuthBridgeEndpoint
{
    // The last rental operation migrated in #41. No application target may be forwarded.
    public function isAllowed(string $method, string $target): bool
    {
        return false;
    }

    /**
     * Reject unsupported destinations before request signing
     * or communication with the Express backend.
     */
    public function validate(string $method, string $target): void
    {
        if (! $this->isAllowed($method, $target)) {
            throw new InvalidArgumentException(
                'Unsupported authentication bridge endpoint.'
            );
        }
    }
}
