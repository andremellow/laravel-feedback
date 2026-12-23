<?php

namespace Andremellow\Feedback\Data;

use InvalidArgumentException;

/** Short machine codes supplied by the app. They are visible through the MCP. */
final class Code
{
    public static function assert(string $value, string $what): void
    {
        if (preg_match('/\A[a-z0-9_]{1,64}\z/', $value) !== 1 || preg_match('/\d{8,}/', $value) === 1) {
            // The value stays out of the message: it could be personal data.
            throw new InvalidArgumentException("Invalid {$what}: use up to 64 characters of a-z, 0-9 and _, without long numbers.");
        }
    }
}
