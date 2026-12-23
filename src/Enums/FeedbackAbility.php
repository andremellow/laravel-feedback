<?php

namespace Andremellow\Feedback\Enums;

/** Abilities checked inside every Action that changes state. */
enum FeedbackAbility: string
{
    case Routine = 'feedback.routine';
    case Support = 'feedback.support';
    case Approve = 'feedback.approve';
    case Publish = 'feedback.publish';
    case Sending = 'feedback.sending';

    /** The token scope that grants this ability, or null when only an administrator session does. */
    public function tokenScope(): ?TokenScope
    {
        return match ($this) {
            self::Routine => TokenScope::Routine,
            self::Support => TokenScope::Support,
            self::Approve, self::Publish, self::Sending => null,
        };
    }
}
