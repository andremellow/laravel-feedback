<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Enums\SuppressionReason;
use Andremellow\Feedback\Services\AuditService;
use Andremellow\Feedback\Services\ConversationService;
use Andremellow\Feedback\Services\OutboundMessageService;
use Andremellow\Feedback\Services\ReachService;
use Andremellow\Feedback\Services\ReplyDraftService;
use Andremellow\Feedback\Services\SuppressionService;
use Andremellow\Feedback\Support\Fingerprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** The person asked in words not to be written to. Unlike the unsubscribe link, this also stops replies. */
final readonly class RegisterStop
{
    public function __construct(
        private ConversationService $conversations,
        private ReplyDraftService $drafts,
        private OutboundMessageService $messages,
        private SuppressionService $suppressions,
        private ReachService $reach,
        private Fingerprint $fingerprint,
        private AuditService $audit,
    ) {}

    public function handle(string $conversationCode): void
    {
        Gate::authorize(FeedbackAbility::Approve);

        $found = $this->conversations->findByCode($conversationCode) ?? throw self::gone();
        // The address may have changed in the app after we wrote.
        $current = $found->recipient->subject_id === null ? null : $this->reach->contact($found->recipient->subject_id);

        DB::transaction(function () use ($found, $current): void {
            $conversation = $this->conversations->lock($found->id);
            $hashes = [$conversation->recipient->address_hash, ...($current === null ? [] : [$this->fingerprint->address($current->email)])];

            foreach (array_unique($hashes) as $hash) {
                $this->suppressions->block($hash, SuppressionReason::Manual);
            }

            $this->messages->cancelWaitingReplies($conversation->id, 'suppressed');
            $this->drafts->rejectOpen($conversation->id);
            $this->conversations->close($conversation);
            $this->audit->record(AuditAction::StopRegistered, $conversation->public_code);
        }, attempts: 3);
    }

    private static function gone(): ValidationException
    {
        return ValidationException::withMessages(['conversation' => __('feedback::panel.conversations.problems.gone')]);
    }
}
