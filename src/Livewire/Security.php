<?php

namespace Andremellow\Feedback\Livewire;

use Andremellow\Feedback\Enums\FeedbackAbility;
use Illuminate\Contracts\View\View;

/** Link the iPhone that approves sensitive actions (odkey). Only when the app doesn't offer it itself. */
final class Security extends PanelComponent
{
    protected function ability(): FeedbackAbility
    {
        return FeedbackAbility::Publish;
    }

    public function render(): View
    {
        return $this->page('security', __('feedback::panel.security.title'));
    }
}
