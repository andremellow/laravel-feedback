<?php

namespace Andremellow\Feedback\Exceptions;

use Andremellow\Feedback\Enums\ToolError;
use RuntimeException;

/** A proposal that cannot be accepted. It carries only a fixed code. */
final class ProposalRefused extends RuntimeException
{
    public function __construct(public readonly ToolError $error)
    {
        parent::__construct($error->value);
    }
}
