<?php

namespace Andremellow\Feedback\Enums;

/** The lists of the panel. */
enum ConversationFilter: string
{
    case Waiting = 'waiting';
    case Review = 'review';
    case Answered = 'answered';
    case All = 'all';
}
