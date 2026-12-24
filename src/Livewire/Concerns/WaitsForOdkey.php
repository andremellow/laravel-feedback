<?php

namespace Andremellow\Feedback\Livewire\Concerns;

use Andremellow\Feedback\Services\OdkeyService;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Odkey\Laravel\Exceptions\ApprovalDenied;
use Odkey\Laravel\Exceptions\ApprovalRequired;
use Odkey\Laravel\Exceptions\NoDeviceLinked;
use Odkey\Laravel\Models\OdkeyApproval;

/**
 * A panel action that waits for the administrator's iPhone. The action asks with `approved()`;
 * while the iPhone decides, the screen polls `odkeyCheck()`, which runs the action again once
 * approved. Running it again spends the approval, so it works one time.
 */
trait WaitsForOdkey
{
    #[Locked]
    public ?string $odkeyApproval = null;

    #[Locked]
    public ?string $odkeyRetry = null;

    public ?string $odkeyProblem = null;

    /**
     * @param  array<string, mixed>  $payload
     * @param  string  $retry  public method of the component to run again once approved
     */
    protected function approved(OdkeyService $odkey, string $action, array $payload, string $summary, string $retry): bool
    {
        $this->odkeyProblem = null;
        if (! $odkey->guards($action)) {
            return true;
        }

        try {
            $odkey->authorize($this->odkeyUser($odkey), $action, $payload, $summary);
        } catch (ApprovalRequired $e) {
            $this->odkeyApproval = $e->approval->id;
            $this->odkeyRetry = $retry;

            return false;
        } catch (ApprovalDenied) {
            $this->odkeyProblem = __('feedback::panel.odkey.denied');

            return false;
        } catch (NoDeviceLinked) {
            $this->odkeyProblem = __('feedback::panel.odkey.no_device');

            return false;
        }

        $this->odkeyApproval = null;
        $this->odkeyRetry = null;

        return true;
    }

    public function odkeyCheck(OdkeyService $odkey): void
    {
        if ($this->odkeyApproval === null) {
            return;
        }

        $approval = $odkey->check($this->odkeyUser($odkey), $this->odkeyApproval);
        if ($approval?->isPending()) {
            return;
        }

        $retry = $this->odkeyRetry;
        $this->odkeyApproval = null;
        $this->odkeyRetry = null;

        if ($approval?->status === OdkeyApproval::APPROVED && is_string($retry) && method_exists($this, $retry)) {
            // Through the browser, so the action runs as any other request (its checks included).
            $this->js('$wire.'.$retry.'()');

            return;
        }

        $this->odkeyProblem = __($approval?->status === OdkeyApproval::DENIED ? 'feedback::panel.odkey.denied' : 'feedback::panel.odkey.expired');
    }

    public function odkeyCancel(): void
    {
        $this->odkeyApproval = null;
        $this->odkeyRetry = null;
    }

    private function odkeyUser(OdkeyService $odkey): Model
    {
        return $odkey->administrator() ?? abort(403);
    }
}
