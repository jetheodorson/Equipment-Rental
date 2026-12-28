<?php

namespace App\Services;

use DomainException;

// Only these public checkout errors may be returned to the SPA.
final class CheckoutException extends DomainException
{
    public static function pastDate(): self
    {
        return new self("Due date cannot be earlier than today's date.", 400);
    }

    public static function missingEquipment(): self
    {
        return new self('Equipment not found.', 404);
    }

    public static function missingBorrower(): self
    {
        return new self('Borrower not found.', 404);
    }

    public static function unavailable(): self
    {
        return new self('Equipment is not available.', 409);
    }

    public static function ineligible(): self
    {
        return new self('Only active borrowers can receive equipment.', 409);
    }
}
