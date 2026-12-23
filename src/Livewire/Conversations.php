<?php

namespace Andremellow\Feedback\Livewire;

use Andremellow\Feedback\Actions\DiscardInbound;
use Andremellow\Feedback\Actions\RefetchInbound;
use Andremellow\Feedback\Enums\ConversationFilter;
use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Services\ConversationService;
use Andremellow\Feedback\Services\InboundMessageService;
use Andremellow\Feedback\Services\SegmentService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

final class Conversations extends PanelComponent
{
    use WithPagination;

    #[Url]
    public string $filter = ConversationFilter::Waiting->value;

    protected function ability(): FeedbackAbility
    {
        return FeedbackAbility::Approve;
    }

    public function discard(DiscardInbound $discard, string $code): void
    {
        $discard->handle($code);
        $this->notice(__('feedback::panel.conversations.discarded'));
    }

    public function fetchAgain(RefetchInbound $refetch): void
    {
        $this->notice(trans_choice('feedback::panel.conversations.fetching', $refetch->handle()));
    }

    public function render(ConversationService $conversations, InboundMessageService $inbound, SegmentService $segments): View
    {
        $filter = ConversationFilter::tryFrom($this->filter) ?? ConversationFilter::Waiting;
        $review = $filter === ConversationFilter::Review;

        return $this->page('conversations', __('feedback::panel.nav.conversations'), [
            'current' => $filter,
            'filters' => ConversationFilter::cases(),
            'conversations' => $conversations->listFor($filter),
            'segments' => $segments->all(),
            'loose' => $review ? $inbound->loose(CarbonImmutable::now()) : null,
            'lost' => $review && $inbound->hasLost(),
        ]);
    }
}
