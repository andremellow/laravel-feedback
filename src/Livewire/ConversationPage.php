<?php

namespace Andremellow\Feedback\Livewire;

use Andremellow\Feedback\Actions\ApproveReply;
use Andremellow\Feedback\Actions\CloseConversation;
use Andremellow\Feedback\Actions\DiscardInbound;
use Andremellow\Feedback\Actions\EditDraft;
use Andremellow\Feedback\Actions\RegisterStop;
use Andremellow\Feedback\Actions\RejectDraft;
use Andremellow\Feedback\Actions\ReleaseInbound;
use Andremellow\Feedback\Actions\ResolveDelivery;
use Andremellow\Feedback\Enums\ConversationStatus;
use Andremellow\Feedback\Enums\DraftStatus;
use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Enums\OutboundStatus;
use Andremellow\Feedback\Livewire\Forms\ReplyForm;
use Andremellow\Feedback\Models\Conversation;
use Andremellow\Feedback\Models\InboundMessage;
use Andremellow\Feedback\Models\OutboundMessage;
use Andremellow\Feedback\Services\ConversationService;
use Andremellow\Feedback\Services\ReachService;
use Andremellow\Feedback\Services\SegmentService;
use Andremellow\Feedback\Services\SuppressionService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/** One conversation. The address and the texts only go to the page, never to the state kept in the browser. */
final class ConversationPage extends PanelComponent
{
    #[Locked]
    public string $code = '';

    public ReplyForm $form;

    protected function ability(): FeedbackAbility
    {
        return FeedbackAbility::Approve;
    }

    public function mount(string $conversation): void
    {
        $this->code = $conversation;
    }

    /** The page sends back the text it showed, as a fingerprint. Another text is never approved. */
    public function approve(ApproveReply $approve, string $draftCode, string $bodyHash): void
    {
        $approve->handle($draftCode, $bodyHash);
        $this->notice(__('feedback::panel.approvals.approved'));
    }

    public function reject(RejectDraft $reject, string $draftCode): void
    {
        $reject->handle($draftCode);
        $this->form->reset();
        $this->notice(__('feedback::panel.approvals.rejected'));
    }

    public function edit(ConversationService $conversations): void
    {
        $draft = $conversations->forPanel($this->code)?->openDraft;

        if ($draft !== null) {
            $this->form->draft = $draft->public_code;
            $this->form->body = (string) $draft->body;
        }
    }

    public function stopEditing(): void
    {
        $this->form->reset();
        $this->resetErrorBag();
    }

    public function saveEdit(EditDraft $edit): void
    {
        $this->form->validate();
        $edit->handle((string) $this->form->draft, $this->form->body);
        $this->form->reset();
        $this->notice(__('feedback::panel.approvals.edited'));
    }

    public function release(ReleaseInbound $release, string $inboundCode): void
    {
        $release->handle($inboundCode);
        $this->notice(__('feedback::panel.conversations.released'));
    }

    public function discard(DiscardInbound $discard, string $inboundCode): void
    {
        $discard->handle($inboundCode);
        $this->notice(__('feedback::panel.conversations.discarded'));
    }

    public function resolve(ResolveDelivery $resolve, string $outboundCode, bool $left): void
    {
        $resolve->handle($outboundCode, $left);
        $this->notice(__('feedback::panel.conversations.resolved'));
    }

    public function stop(RegisterStop $stop): void
    {
        $stop->handle($this->code);
        $this->form->reset();
        $this->notice(__('feedback::panel.conversations.stopped'));
    }

    public function close(CloseConversation $close): void
    {
        $close->handle($this->code);
        $this->form->reset();
        $this->notice(__('feedback::panel.conversations.closed_now'));
    }

    public function render(ConversationService $conversations, SegmentService $segments, ReachService $reach, SuppressionService $suppressions): View
    {
        $conversation = $conversations->forPanel($this->code) ?? abort(404);
        $recipient = $conversation->recipient;

        return $this->page('conversation', __('feedback::panel.conversations.one'), [
            'conversation' => $conversation,
            'segment' => $segments->find($conversation->segment_key),
            'contact' => $recipient->subject_id === null ? null : $reach->contact($recipient->subject_id),
            'blocked' => $suppressions->reasonFor($recipient->address_hash),
            'messages' => self::timeline($conversation),
            'draft' => $conversation->openDraft,
            'withdrawn' => self::withdrawn($conversation),
            'leaving' => in_array($conversation->openDraft?->message?->status, [OutboundStatus::Pending, OutboundStatus::Sending], true),
        ]);
    }

    /** The approved text that another message of the person kept from leaving, until there is a new proposal. */
    private static function withdrawn(Conversation $conversation): ?string
    {
        $draft = $conversation->latestDraft;
        $kept = $draft?->status === DraftStatus::Stale && in_array($draft->message?->status, [OutboundStatus::Pending, OutboundStatus::Canceled], true);

        return $kept && in_array($conversation->status, [ConversationStatus::AwaitingUs, ConversationStatus::NeedsAttention], true) ? $draft->body : null;
    }

    /**
     * Both sides in the order they happened. What never left is not part of the conversation.
     *
     * @return Collection<int, InboundMessage|OutboundMessage>
     */
    private static function timeline(Conversation $conversation): Collection
    {
        return $conversation->inboundMessages->toBase()->reverse()
            ->concat($conversation->outboundMessages->reverse()->reject(fn (OutboundMessage $message): bool => in_array($message->status, [OutboundStatus::Canceled, OutboundStatus::Pending], true)))
            ->sortBy(fn (InboundMessage|OutboundMessage $message) => $message instanceof InboundMessage ? $message->received_at : $message->sent_at ?? $message->created_at)
            ->values();
    }
}
