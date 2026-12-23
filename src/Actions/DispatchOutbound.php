<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Contracts\MailGateway;
use Andremellow\Feedback\Data\Contact;
use Andremellow\Feedback\Data\OutboundEmail;
use Andremellow\Feedback\Data\SendResult;
use Andremellow\Feedback\Enums\ContactPolicy;
use Andremellow\Feedback\Enums\DraftStatus;
use Andremellow\Feedback\Enums\OutboundKind;
use Andremellow\Feedback\Enums\OutboundStatus;
use Andremellow\Feedback\Enums\SendOutcome;
use Andremellow\Feedback\Enums\SuppressionReason;
use Andremellow\Feedback\Enums\TemplateVersionStatus;
use Andremellow\Feedback\Exceptions\ClaimRefused;
use Andremellow\Feedback\Models\Conversation;
use Andremellow\Feedback\Models\OutboundMessage;
use Andremellow\Feedback\Services\ConversationService;
use Andremellow\Feedback\Services\OutboundMessageService;
use Andremellow\Feedback\Services\QuotaService;
use Andremellow\Feedback\Services\ReachService;
use Andremellow\Feedback\Services\ReplyDraftService;
use Andremellow\Feedback\Services\SegmentService;
use Andremellow\Feedback\Services\SettingService;
use Andremellow\Feedback\Services\SuppressionService;
use Andremellow\Feedback\Support\Fingerprint;
use Andremellow\Feedback\Support\SendingConfiguration;
use Andremellow\Feedback\Support\UnsubscribeLink;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sends one waiting message at most once. Every rule is checked again, then a short transaction
 * takes the message and its place in the quota, and only after that the provider is called.
 */
final readonly class DispatchOutbound
{
    public function __construct(
        private MailGateway $gateway,
        private OutboundMessageService $messages,
        private ConversationService $conversations,
        private ReplyDraftService $drafts,
        private SegmentService $segments,
        private ReachService $reach,
        private SuppressionService $suppressions,
        private SettingService $settings,
        private QuotaService $quota,
        private SendingConfiguration $configuration,
        private Fingerprint $fingerprint,
        private UnsubscribeLink $unsubscribe,
        private CancelOutbound $cancel,
    ) {}

    public function handle(int $outboundId): void
    {
        $now = CarbonImmutable::now();
        $message = $this->messages->find($outboundId);

        if ($message === null || $message->status !== OutboundStatus::Pending) {
            return;
        }

        try {
            $email = $this->prepare($message, $now);
            $claimed = DB::transaction(fn (): bool => $this->claim($message, $email, $now), attempts: 3);
        } catch (ClaimRefused $refused) {
            $this->cancel->handle($message, $refused->reason);

            return;
        }

        if ($claimed) {
            $this->record($message, $this->gateway->send($email));
        }
    }

    private function prepare(OutboundMessage $message, CarbonImmutable $now): OutboundEmail
    {
        $recipient = $message->conversation->recipient;

        if ($this->configuration->missing() !== []) {
            throw new ClaimRefused('not_configured');
        }

        if ($recipient->subject_id === null || $message->body === null) {
            throw new ClaimRefused('account_gone');
        }

        $automatic = $message->kind === OutboundKind::Automatic;
        $contact = $automatic ? $this->automaticContact($message, $now) : $this->reach->contact($recipient->subject_id);
        $link = $automatic ? $this->unsubscribe->for($recipient->public_code) : null;

        return new OutboundEmail(
            from: $this->configuration->from(),
            to: $contact?->email ?? throw new ClaimRefused('no_contact'),
            replyTo: $this->configuration->replyAddress($message->conversation->reply_token),
            subject: $message->subject,
            text: $message->body,
            idempotencyKey: 'fb-'.$message->public_code,
            headers: $link === null ? [] : ['List-Unsubscribe' => "<{$link}>", 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'],
        );
    }

    private function automaticContact(OutboundMessage $message, CarbonImmutable $now): ?Contact
    {
        $recipient = $message->conversation->recipient;
        $segment = $this->segments->find($message->conversation->segment_key);

        if (! $this->configuration->windowIsOpen($now)) {
            throw new ClaimRefused('outside_sending_hours');
        }

        if ($segment === null || $segment->contact !== ContactPolicy::Email) {
            throw new ClaimRefused('group_changed');
        }

        if ($message->templateVersion?->status !== TemplateVersionStatus::Published) {
            throw new ClaimRefused('template_changed');
        }

        $reach = $this->reach->check($segment, (string) $recipient->subject_id, $now);

        return match (true) {
            $reach->blockedBy !== null => throw new ClaimRefused($reach->blockedBy),
            // The next run writes the row again with the new address and its own guard.
            $reach->addressHash !== $recipient->address_hash => throw new ClaimRefused('address_changed'),
            default => $reach->contact,
        };
    }

    /** Answers false when another worker already took it. Anything refused undoes the whole claim. */
    private function claim(OutboundMessage $message, OutboundEmail $email, CarbonImmutable $now): bool
    {
        $conversation = $this->conversations->lock($message->conversation_id);

        if (! $this->messages->claim($message->id, $now)) {
            return false;
        }

        if (! $this->settings->sendingEnabled()) {
            throw new ClaimRefused('sending_off');
        }

        $blocked = $this->suppressions->reasonFor($this->fingerprint->address($email->to));

        // A person who unsubscribed and then wrote to us still gets an answer.
        if ($blocked !== null && ($message->kind === OutboundKind::Automatic || $blocked !== SuppressionReason::Unsubscribed)) {
            throw new ClaimRefused('suppressed');
        }

        if ($message->kind === OutboundKind::Reply) {
            $draft = $this->drafts->lock((int) $message->draft_id);

            if ($conversation->last_inbound_id !== $draft->based_on_inbound_id) {
                throw new ClaimRefused('new_message');
            }

            // The text that leaves, the text in the row and the text somebody approved are one and the same.
            if ($draft->status !== DraftStatus::Approved || $draft->body_hash !== $message->body_hash || $message->body_hash !== hash('sha256', $email->text)) {
                throw new ClaimRefused('draft_changed');
            }

            if (! $this->drafts->consumeApproval($draft->id, $message->body_hash, $now)) {
                throw new ClaimRefused('approval_expired');
            }
        }

        if (! $this->quota->reserve($message->kind, $now)) {
            throw new ClaimRefused('limit_reached');
        }

        return true;
    }

    private function record(OutboundMessage $message, SendResult $result): void
    {
        [$status, $values] = match ($result->outcome) {
            SendOutcome::Accepted => [OutboundStatus::Sent, ['provider_message_id' => $result->providerMessageId, 'sent_at' => CarbonImmutable::now()]],
            SendOutcome::Rejected => [OutboundStatus::Failed, ['failure_code' => $result->code]],
            SendOutcome::NotSent => [OutboundStatus::Canceled, ['failure_code' => $result->code]],
            SendOutcome::Unknown => [OutboundStatus::NeedsReview, ['failure_code' => $result->code]],
        };

        DB::transaction(function () use ($message, $status, $values): void {
            // The conversation first, as everywhere else: another order could deadlock with an account being forgotten.
            $conversation = $this->conversations->lock($message->conversation_id);

            if (! $this->messages->finish($message->id, $status, $values)) {
                return;
            }

            match ($status) {
                OutboundStatus::Sent => $this->markSent($message),
                OutboundStatus::Canceled => $this->reopenDraft($message, $conversation),
                default => $this->askForReview($message, $status, $conversation),
            };
        }, attempts: 3);
    }

    private function markSent(OutboundMessage $message): void
    {
        if ($message->draft_id !== null) {
            $this->drafts->setStatus($message->draft_id, DraftStatus::Approved, DraftStatus::Sent);
            $this->conversations->answered($message->conversation_id, $message->draft?->based_on_inbound_id);
        }
    }

    /** A refused text that no longer answers anything needs nobody. An uncertain send always does. */
    private function askForReview(OutboundMessage $message, OutboundStatus $status, Conversation $conversation): void
    {
        $outdated = $message->draft_id !== null && $this->drafts->markOutdated($message->draft_id, $conversation->last_inbound_id);

        if (! $outdated || $status === OutboundStatus::NeedsReview) {
            $this->conversations->flag($message->conversation_id);
        }
    }

    private function reopenDraft(OutboundMessage $message, Conversation $conversation): void
    {
        if ($message->draft_id !== null) {
            $this->drafts->reopen($message->draft_id, $conversation->last_inbound_id);
        }
    }
}
