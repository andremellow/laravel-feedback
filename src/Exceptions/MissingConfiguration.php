<?php

namespace Andremellow\Feedback\Exceptions;

use RuntimeException;

final class MissingConfiguration extends RuntimeException
{
    public static function for(string $key, string $expected): self
    {
        return new self("feedback.{$key} must be {$expected}.");
    }
}
