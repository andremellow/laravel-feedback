<?php

namespace Andremellow\Feedback\Exceptions;

use RuntimeException;

/** Rolls back a claim. The message goes back to canceled with this reason and was never handed to the provider. */
final class ClaimRefused extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct("The message cannot leave: {$reason}.");
    }
}
