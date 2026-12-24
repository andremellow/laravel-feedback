{{-- Waiting for the administrator's iPhone, or why the action did not run. --}}
@if ($this->odkeyApproval)
    <div class="feedback-card feedback-odkey" role="status" wire:poll.2s="odkeyCheck">
        <p><strong>{{ __('feedback::panel.odkey.waiting') }}</strong></p>
        <p class="feedback-muted">{{ __('feedback::panel.odkey.waiting_text') }}</p>
        <button type="button" wire:click="odkeyCancel">{{ __('feedback::panel.odkey.cancel') }}</button>
    </div>
@elseif ($this->odkeyProblem)
    <p class="feedback-error" role="alert">{{ $this->odkeyProblem }}</p>
@endif
