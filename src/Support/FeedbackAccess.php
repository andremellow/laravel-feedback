<?php

namespace Andremellow\Feedback\Support;

use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Models\AccessToken;
use Illuminate\Contracts\Auth\Authenticatable;

/** Answers the package Gates. A token only reaches its own scope; the rest needs an administrator session. */
final readonly class FeedbackAccess
{
    public function __construct(private Administrators $administrators) {}

    public function allows(Authenticatable $user, FeedbackAbility $ability): bool
    {
        if ($user instanceof AccessToken) {
            return $ability->tokenScope() === $user->scope
                && $user->isUsable()
                && $this->administrators->find($user->admin_id) !== null;
        }

        return $ability->tokenScope() === null && $this->administrators->includes($user);
    }
}
