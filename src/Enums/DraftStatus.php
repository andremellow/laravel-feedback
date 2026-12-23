<?php

namespace Andremellow\Feedback\Enums;

enum DraftStatus: string
{
    case Proposed = 'proposed';
    case Approved = 'approved';
    case Sent = 'sent';
    case Rejected = 'rejected';
    case Superseded = 'superseded';
    case Stale = 'stale';

    /** Still waiting for a decision or for its turn to leave. */
    public function isOpen(): bool
    {
        return $this === self::Proposed || $this === self::Approved;
    }
}
