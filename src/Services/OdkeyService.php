<?php

namespace Andremellow\Feedback\Services;

use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\Eloquent\Model;
use Odkey\Laravel\Exceptions\ApprovalDenied;
use Odkey\Laravel\Exceptions\ApprovalRequired;
use Odkey\Laravel\Exceptions\NoDeviceLinked;
use Odkey\Laravel\Models\OdkeyApproval;
use Odkey\Laravel\Odkey;

/**
 * Approvals on the administrator's iPhone, through the app's odkey identity (odkey/laravel).
 * Off by default; the app turns it on after `php artisan odkey:install`.
 */
final readonly class OdkeyService
{
    public function __construct(private Config $config, private Auth $auth, private Odkey $odkey) {}

    /** The administrator signed in to the panel, whose iPhone approves. */
    public function administrator(): ?Model
    {
        $user = $this->auth->guard($this->config->get('feedback.admin_guard'))->user();

        return $user instanceof Model ? $user : null;
    }

    public function enabled(): bool
    {
        return (bool) $this->config->get('feedback.odkey.enabled');
    }

    /** Does this action wait for the iPhone? Names without the `feedback.` prefix, as in the config. */
    public function guards(string $action): bool
    {
        return $this->enabled() && in_array($action, (array) $this->config->get('feedback.odkey.actions'), true);
    }

    /** The panel screen to link an iPhone. Hidden when the app already offers one. */
    public function showsPairing(): bool
    {
        return $this->enabled() && (bool) $this->config->get('feedback.odkey.pairing_ui');
    }

    /**
     * Returns when the iPhone approved this action with this data (and spends the approval).
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws ApprovalRequired|ApprovalDenied|NoDeviceLinked
     */
    public function authorize(Model $user, string $action, array $payload, string $summary): void
    {
        $this->odkey->authorize($user, 'feedback.'.$action, $payload, $summary, OdkeyApproval::ONCE, (int) $this->config->get('feedback.odkey.ttl'));
    }

    /** The approval the panel waits for, refreshed from the relay. */
    public function check(Model $user, string $id): ?OdkeyApproval
    {
        $approval = $this->odkey->find($user, $id);

        return $approval === null ? null : $this->odkey->refresh($approval);
    }
}
