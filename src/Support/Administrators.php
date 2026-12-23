<?php

namespace Andremellow\Feedback\Support;

use Andremellow\Feedback\Enums\FeedbackAbility;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\Eloquent\Model;

/** Who administers the app, according to the Gate the app chose. Anything missing means nobody. */
final readonly class Administrators
{
    public function __construct(
        private Gate $gate,
        private Auth $auth,
        private Config $config,
    ) {}

    public function includes(Authenticatable $user): bool
    {
        $name = $this->config->get('feedback.admin_gate');

        if (! is_string($name) || $name === '' || FeedbackAbility::tryFrom($name) !== null || ! $this->gate->has($name)) {
            return false;
        }

        return $this->gate->forUser($user)->allows($name);
    }

    /** The administrator signed in to the panel, or null. A token is never one. */
    public function current(): (Authenticatable&Model)|null
    {
        $user = $this->auth->guard($this->config->get('feedback.admin_guard'))->user();

        return $user instanceof Model && $this->includes($user) ? $user : null;
    }

    /** The current administrator behind an id, or null when the account is gone or lost the access. */
    public function find(string $id): ?Authenticatable
    {
        $guard = $this->config->get('feedback.admin_guard');
        $provider = $this->auth->createUserProvider($this->config->get("auth.guards.{$guard}.provider"));
        $user = $provider?->retrieveById($id);

        return $user !== null && $this->includes($user) ? $user : null;
    }
}
