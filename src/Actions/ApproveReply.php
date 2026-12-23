<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\ConversationStatus;
use Andremellow\Feedback\Enums\DraftStatus;
use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Jobs\SendOutbound;
use Andremellow\Feedback\Models\Conversation;
use Andremellow\Feedback\Models\OutboundMessage;
use Andremellow\Feedback\Models\ReplyDraft;
use Andremellow\Feedback\Services\AuditService;
use Andremellow\Feedback\Services\ConversationService;
use Andremellow\Feedback\Services\OutboundMessageService;
use Andremellow\Feedback\Services\ReplyDraftService;
use Andremellow\Feedback\Services\SettingService;
use Andremellow\Feedback\Support\FeedbackQueue;
use Andremellow\Feedback\Support\SendingConfiguration;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Approves one exact text for one message and puts it in the queue. The approval lasts minutes and works once. */
final readonly class ApproveReply
{
    private const int MAX_MINUTES = 10;

    public function __construct(
        private ConversationService $conversations,
        private ReplyDraftService $drafts,
        private OutboundMessageService $messages,
        private SettingService $settings,
        private SendingConfiguration $configuration,
        private FeedbackQueue $queue,
        private AuditService $audit,
        private Config $config,
    ) {}

    /** @param  string  $bodyHash  Fingerprint of the text the person has on the screen. */
    public function handle(string $draftCode, string $bodyHash): OutboundMessage
    {
        Gate::authorize(FeedbackAbility::Approve);

        if ($this->configuration->missing() !== [] || ! $this->settings->sendingEnabled()) {
            throw self::refused('sending_off');
        }

        $found = $this->drafts->findByCode($draftCode) ?? throw self::refused('gone');

        return DB::transaction(function () use ($found, $bodyHash): OutboundMessage {
            $conversation = $this->conversations->lock($found->conversation_id);
            $draft = $this->drafts->lock($found->id);
            $this->check($conversation, $draft, $bodyHash);

            $subject = $this->messages->subjectOf($conversation->id) ?? throw self::refused('gone');
            $minutes = min(self::MAX_MINUTES, max(1, (int) $this->config->get('feedback.approval_minutes')));
            $this->drafts->approve($draft, (string) $this->audit->actor()[1], CarbonImmutable::now(), $minutes);
            $message = $this->messages->queueReply($conversation, $draft, "Re: {$subject}") ?? throw self::refused('gone');

            $this->audit->record(AuditAction::ReplyApproved, $draft->public_code);
            $this->queue->push(new SendOutbound($message->id));

            return $message;
        }, attempts: 3);
    }

    private function check(Conversation $conversation, ReplyDraft $draft, string $bodyHash): void
    {
        $problem = match (true) {
            $draft->based_on_inbound_id !== $conversation->last_inbound_id => 'new_message',
            $draft->status !== DraftStatus::Proposed,
            $draft->body === null,
            $conversation->status === ConversationStatus::Closed,
            $conversation->recipient->subject_id === null => 'gone',
            ! hash_equals($draft->body_hash, $bodyHash),
            ! hash_equals($draft->body_hash, hash('sha256', $draft->body)) => 'changed',
            default => null,
        };

        if ($problem !== null) {
            throw self::refused($problem);
        }
    }

    private static function refused(string $problem): ValidationException
    {
        return ValidationException::withMessages(['draft' => __("feedback::panel.approvals.problems.{$problem}")]);
    }
}
