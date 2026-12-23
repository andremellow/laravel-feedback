<?php

namespace Andremellow\Feedback\Enums;

enum HoldReason: string
{
    case SenderMismatch = 'sender_mismatch';
    case AuthenticationNotPassed = 'authentication_not_passed';
    case ContactUnavailable = 'contact_unavailable';
    /** Only HTML, only a quote or only a signature: there is nothing to give to the assistant. */
    case NoText = 'no_text';
    /** The provider no longer has the message. */
    case ContentUnavailable = 'content_unavailable';
}
