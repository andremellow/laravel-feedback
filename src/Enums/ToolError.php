<?php

namespace Andremellow\Feedback\Enums;

/** Everything an assistant may learn about a failure. */
enum ToolError: string
{
    case Unavailable = 'unavailable';
    case InvalidText = 'invalid_text';
    case LimitReached = 'limit_reached';
}
