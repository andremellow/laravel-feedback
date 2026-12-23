<?php

namespace Andremellow\Feedback\Enums;

enum ConversationStatus: string
{
    case AwaitingThem = 'awaiting_them';
    case AwaitingUs = 'awaiting_us';
    case NeedsAttention = 'needs_attention';
    case Closed = 'closed';
}
