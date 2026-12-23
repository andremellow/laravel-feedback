<?php

namespace Andremellow\Feedback\Enums;

enum OutboundStatus: string
{
    case Pending = 'pending';
    case Sending = 'sending';
    case Sent = 'sent';
    case Failed = 'failed';
    case NeedsReview = 'needs_review';
    case Canceled = 'canceled';
}
