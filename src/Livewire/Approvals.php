<?php

namespace Andremellow\Feedback\Livewire;

use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Services\ReplyDraftService;
use Andremellow\Feedback\Services\SegmentService;
use Illuminate\Contracts\View\View;
use Livewire\WithPagination;

/** What waits for approval. The decision happens in the conversation, with everything the person wrote in sight. */
final class Approvals extends PanelComponent
{
    use WithPagination;

    protected function ability(): FeedbackAbility
    {
        return FeedbackAbility::Approve;
    }

    public function render(ReplyDraftService $drafts, SegmentService $segments): View
    {
        return $this->page('approvals', __('feedback::panel.nav.approvals'), ['drafts' => $drafts->waitingApproval(), 'segments' => $segments->all()]);
    }
}
