<?php

namespace Andremellow\Feedback\Support;

use SensitiveParameter;

final class MailAddress
{
    /** The one address in "Name <address>" or in a bare address. Anything ambiguous has none. */
    public static function bare(#[SensitiveParameter] string $value): ?string
    {
        $value = trim($value);

        if (preg_match_all('/<([^<>]*)>/', $value, $matches) === 1 && str_ends_with($value, '>')) {
            $value = trim($matches[1][0]);
        }

        return preg_match('/\A[^\s<>,;"@]+@[^\s<>,;"@]+\z/', $value) === 1 ? strtolower($value) : null;
    }
}
