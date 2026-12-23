<?php

namespace Andremellow\Feedback\Enums;

enum SuppressionReason: string
{
    case Unsubscribed = 'unsubscribed';
    case Bounced = 'bounced';
    case Complained = 'complained';
    case Manual = 'manual';
}
