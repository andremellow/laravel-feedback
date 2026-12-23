<?php

namespace Andremellow\Feedback\Exceptions;

use RuntimeException;

/** Carries a code only. Provider messages may repeat an address. */
final class MailGatewayUnavailable extends RuntimeException
{
    public static function because(string $code): self
    {
        return new self("The mail provider did not answer as expected ({$code}).");
    }
}
