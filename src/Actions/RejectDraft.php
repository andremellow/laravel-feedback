<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\DraftStatus;
use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Services\AuditService;
use Andremellow\Feedback\Services\ConversationService;
use Andremellow\Feedback\Services\OutboundMessageService;
use Andremellow\Feedback\Services\ReplyDraftService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Refuses a text, also one already approved while it still waits in the queue. */
final readonly class RejectDraft
{
    public function __construct(
        private ConversationService $conversations,
        private ReplyDraftService $drafts,
        private OutboundMessageService $messages,
        private AuditService $audit,
    ) {}

    public function handle(string $draftCode): void
    {
        Gate::authorize(FeedbackAbility::Approve);

        $found = $this->drafts->findByCode($draftCode) ?? throw self::gone();

        DB::transaction(function () use ($found): void {
            $this->conversations->lock($found->conversation_id);
            $draft = $this->drafts->lock($found->id);

            if (! $draft->status->isOpen() || ! $this->messages->withdrawReply($draft->id, 'rejected')) {
                throw self::gone();
            }

            $this->drafts->setStatus($draft->id, $draft->status, DraftStatus::Rejected);
            $this->audit->record(AuditAction::DraftRejected, $draft->public_code);
        }, attempts: 3);
    }

    private static function gone(): ValidationException
    {
        return ValidationException::withMessages(['draft' => __('feedback::panel.approvals.problems.gone')]);
    }
}
