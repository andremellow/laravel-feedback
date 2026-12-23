<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Services\AuditService;
use Andremellow\Feedback\Services\ConversationService;
use Andremellow\Feedback\Services\InboundMessageService;
use Andremellow\Feedback\Services\OutboundMessageService;
use Andremellow\Feedback\Services\RecipientService;
use Andremellow\Feedback\Services\ReplyDraftService;
use Illuminate\Support\Facades\DB;

/**
 * Erases everything a removed account said and was told. What stays cannot be read or linked to
 * the account; the fingerprint of the address keeps a new account from being written to again.
 */
final readonly class ForgetSubject
{
    public function __construct(
        private RecipientService $recipients,
        private ConversationService $conversations,
        private InboundMessageService $inbound,
        private ReplyDraftService $drafts,
        private OutboundMessageService $messages,
        private AuditService $audit,
    ) {}

    public function handle(string $subjectId): void
    {
        DB::transaction(function () use ($subjectId): void {
            $recipient = $this->recipients->lockBySubject($subjectId);

            if ($recipient === null) {
                return;
            }

            $conversationIds = $this->conversations->lockAndCloseAll($recipient);

            $this->inbound->eraseUnmatched([$recipient->address_hash, ...$this->inbound->sendersOf($conversationIds)]);
            $this->inbound->erase($conversationIds);
            $this->messages->erase($conversationIds);
            $this->drafts->erase($conversationIds);
            $this->recipients->unlink($recipient);
            $this->audit->record(AuditAction::SubjectForgotten, $recipient->public_code);
        }, attempts: 3);
    }
}
