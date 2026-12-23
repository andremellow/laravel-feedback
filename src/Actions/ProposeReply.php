<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Enums\ActorType;
use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\ConversationStatus;
use Andremellow\Feedback\Enums\DraftStatus;
use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Enums\ToolError;
use Andremellow\Feedback\Exceptions\ProposalRefused;
use Andremellow\Feedback\Models\ReplyDraft;
use Andremellow\Feedback\Services\AuditService;
use Andremellow\Feedback\Services\ConversationService;
use Andremellow\Feedback\Services\ReplyDraftService;
use Andremellow\Feedback\Support\ReplyText;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Keeps the text of an assistant for a person to read. It never sends anything. */
final readonly class ProposeReply
{
    public function __construct(private ConversationService $conversations, private ReplyDraftService $drafts, private AuditService $audit) {}

    public function handle(string $conversationCode, string $body): ReplyDraft
    {
        Gate::authorize(FeedbackAbility::Support);

        $body = ReplyText::clean($body) ?? throw new ProposalRefused(ToolError::InvalidText);

        return DB::transaction(function () use ($conversationCode, $body): ReplyDraft {
            $conversation = $this->conversations->lockByCode($conversationCode);

            if ($conversation?->status !== ConversationStatus::AwaitingUs || $conversation->last_inbound_id === null || $conversation->recipient->subject_id === null) {
                throw new ProposalRefused(ToolError::Unavailable);
            }

            $open = $this->drafts->openOf($conversation->id);

            // A text that a person wrote or already approved is not for an assistant to replace.
            if ($open !== null && ($open->status === DraftStatus::Approved || $open->author_type !== ActorType::Token)) {
                throw new ProposalRefused(ToolError::Unavailable);
            }

            if ($this->drafts->proposalsLeft($conversation->last_inbound_id) === 0) {
                throw new ProposalRefused(ToolError::LimitReached);
            }

            [$author, $reference] = $this->audit->actor();
            $draft = $this->drafts->propose($conversation, $body, $author, $reference);
            $this->audit->record(AuditAction::ReplyProposed, $draft->public_code);

            return $draft;
        }, attempts: 3);
    }
}
