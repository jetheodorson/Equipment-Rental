<?php

namespace App\Services;

use DomainException;

final class ReturnException extends DomainException
{
    public static function inactive(): self
    {
        return new self('No active loans with the id provided.', 404);
    }

    public static function relationship(): self
    {
        return new self('The loan has an invalid equipment or borrower reference.', 409);
    }

    public static function chronology(): self
    {
        return new self('Return date cannot precede checkout date.', 409);
    }
}
