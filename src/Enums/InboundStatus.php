<?php

namespace Andremellow\Feedback\Enums;

enum InboundStatus: string
{
    case Received = 'received';
    case Released = 'released';
    case Held = 'held';
    case IgnoredAuto = 'ignored_auto';
    case Unmatched = 'unmatched';
    case Purged = 'purged';
}
