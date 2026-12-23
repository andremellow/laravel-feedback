<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\ConversationStatus;
use Andremellow\Feedback\Enums\DraftStatus;
use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Models\Conversation;
use Andremellow\Feedback\Models\ReplyDraft;
use Andremellow\Feedback\Services\AuditService;
use Andremellow\Feedback\Services\ConversationService;
use Andremellow\Feedback\Services\OutboundMessageService;
use Andremellow\Feedback\Services\ReplyDraftService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * An administrator looked at the provider and says if an uncertain message left. Nothing is sent
 * again: a reply that did not leave comes back as a new text, which needs a new approval.
 */
final readonly class ResolveDelivery
{
    public function __construct(
        private OutboundMessageService $messages,
        private ConversationService $conversations,
        private ReplyDraftService $drafts,
        private AuditService $audit,
    ) {}

    public function handle(string $outboundCode, bool $left): void
    {
        Gate::authorize(FeedbackAbility::Approve);

        $found = $this->messages->findByCode($outboundCode) ?? throw self::settled();

        DB::transaction(function () use ($found, $left): void {
            $conversation = $this->conversations->lock($found->conversation_id);
            $draft = $found->draft_id === null ? null : $this->drafts->lock($found->draft_id);

            if (! $this->messages->resolve($found->id, $left, CarbonImmutable::now())) {
                throw self::settled();
            }

            if ($draft !== null) {
                $left ? $this->markSent($draft) : $this->offerAgain($conversation, $draft);
            }

            $this->conversations->refreshStatus($conversation);
            $this->audit->record(AuditAction::ReviewResolved, $found->public_code, ['result' => $left ? 'left' : 'did_not_leave']);
        }, attempts: 3);
    }

    /** It left, even if the person wrote again before anybody knew. */
    private function markSent(ReplyDraft $draft): void
    {
        if (in_array($draft->status, [DraftStatus::Approved, DraftStatus::Stale], true)) {
            $this->drafts->setStatus($draft->id, $draft->status, DraftStatus::Sent);
        }
    }

    private function offerAgain(Conversation $conversation, ReplyDraft $draft): void
    {
        if (! $this->drafts->setStatus($draft->id, DraftStatus::Approved, DraftStatus::Superseded)) {
            return;
        }

        if ($draft->body !== null && $conversation->status !== ConversationStatus::Closed && $draft->based_on_inbound_id === $conversation->last_inbound_id) {
            $this->drafts->propose($conversation, $draft->body, $draft->author_type, $draft->author_ref);
        }
    }

    private static function settled(): ValidationException
    {
        return ValidationException::withMessages(['outbound' => __('feedback::panel.conversations.problems.settled')]);
    }
}
