<?php

namespace Andremellow\Feedback\Enums;

enum QuotaKind: string
{
    case Automatic = 'automatic';
    case Total = 'total';
    case Account = 'account';
    case Inbound = 'inbound';
}
