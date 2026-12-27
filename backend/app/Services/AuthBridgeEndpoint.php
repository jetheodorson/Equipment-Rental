<?php

namespace App\Services;

use InvalidArgumentException;

final class AuthBridgeEndpoint
{
    /**
     * Explicitly approved Express resource endpoints.
     *
     * Authentication, session management, health checks, and
     * arbitrary forwarding destinations are intentionally excluded.
     */
    private const ENDPOINTS = [
        'GET' => [
            '#\A/equipment\z#',
            '#\A/equipment/[1-9][0-9]*/history\z#',
            '#\A/users\z#',
            '#\A/loans\z#',
            '#\A/loans/my\z#',
            '#\A/loans/active\z#',
            '#\A/loans/overdue\z#',
            '#\A/loans/checkout-options\z#',
            '#\A/loans/borrower/[1-9][0-9]*\z#',
            '#\A/loans/borrower/history/[1-9][0-9]*\z#',
        ],

        'POST' => [
            '#\A/equipment\z#',
            '#\A/users\z#',
            '#\A/loans/checkout\z#',
        ],

        'PUT' => [
            '#\A/equipment/[1-9][0-9]*\z#',
            '#\A/users/[1-9][0-9]*\z#',
        ],

        'PATCH' => [
            '#\A/loans/[1-9][0-9]*/return\z#',
        ],

        'DELETE' => [
            '#\A/equipment/[1-9][0-9]*\z#',
            '#\A/users/[1-9][0-9]*\z#',
        ],
    ];

    /**
     * Determine whether the HTTP method and resource target
     * match an explicitly approved transitional endpoint.
     */
    public function isAllowed(string $method, string $target): bool
    {
        $patterns = self::ENDPOINTS[$method] ?? [];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $target) === 1) {
                return true;
            }
        }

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
