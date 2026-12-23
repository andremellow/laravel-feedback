<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Services\AuditService;
use Andremellow\Feedback\Services\ConversationService;
use Andremellow\Feedback\Services\OutboundMessageService;
use Andremellow\Feedback\Services\ReplyDraftService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Nothing more to say. A new message of the person opens the conversation again. */
final readonly class CloseConversation
{
    public function __construct(
        private ConversationService $conversations,
        private ReplyDraftService $drafts,
        private OutboundMessageService $messages,
        private AuditService $audit,
    ) {}

    public function handle(string $conversationCode): void
    {
        Gate::authorize(FeedbackAbility::Approve);

        DB::transaction(function () use ($conversationCode): void {
            $conversation = $this->conversations->lockByCode($conversationCode)
                ?? throw ValidationException::withMessages(['conversation' => __('feedback::panel.conversations.problems.gone')]);

            $this->messages->cancelWaitingReplies($conversation->id, 'closed');
            $this->drafts->rejectOpen($conversation->id);
            $this->conversations->close($conversation);
            $this->audit->record(AuditAction::ConversationClosed, $conversation->public_code);
        }, attempts: 3);
    }
}
