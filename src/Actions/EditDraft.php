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
use Andremellow\Feedback\Support\ReplyText;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Replaces a text with the words of an administrator. The new text needs an approval of its own. */
final readonly class EditDraft
{
    public function __construct(
        private ConversationService $conversations,
        private ReplyDraftService $drafts,
        private OutboundMessageService $messages,
        private AuditService $audit,
    ) {}

    public function handle(string $draftCode, string $body): ReplyDraft
    {
        Gate::authorize(FeedbackAbility::Approve);

        $body = ReplyText::clean($body) ?? throw ValidationException::withMessages(['body' => __('feedback::panel.approvals.problems.text')]);
        $found = $this->drafts->findByCode($draftCode) ?? throw self::refused('gone');

        return DB::transaction(function () use ($found, $body): ReplyDraft {
            $conversation = $this->conversations->lock($found->conversation_id);
            $draft = $this->drafts->lock($found->id);
            $this->check($conversation, $draft);

            if ($draft->status === DraftStatus::Proposed && $draft->body === $body) {
                return $draft;
            }

            if (! $this->messages->withdrawReply($draft->id, 'draft_changed')) {
                throw self::refused('gone');
            }

            $this->drafts->setStatus($draft->id, $draft->status, DraftStatus::Superseded);
            [$author, $reference] = $this->audit->actor();
            $edited = $this->drafts->propose($conversation, $body, $author, $reference);
            $this->audit->record(AuditAction::DraftEdited, $edited->public_code);

            return $edited;
        }, attempts: 3);
    }

    private function check(Conversation $conversation, ReplyDraft $draft): void
    {
        if ($draft->based_on_inbound_id !== $conversation->last_inbound_id) {
            throw self::refused('new_message');
        }

        if (! $draft->status->isOpen() || $conversation->status === ConversationStatus::Closed || $conversation->recipient->subject_id === null) {
            throw self::refused('gone');
        }
    }

    private static function refused(string $problem): ValidationException
    {
        return ValidationException::withMessages(['draft' => __("feedback::panel.approvals.problems.{$problem}")]);
    }
}
