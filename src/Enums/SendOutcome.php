<?php

namespace Andremellow\Feedback\Enums;

enum SendOutcome: string
{
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case NotSent = 'not_sent';
    case Unknown = 'unknown';
}
