<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Contracts\AudienceProvider;
use Andremellow\Feedback\Contracts\MailGateway;
use Andremellow\Feedback\Data\InboundEmail;
use Andremellow\Feedback\Enums\ConversationStatus;
use Andremellow\Feedback\Enums\HoldReason;
use Andremellow\Feedback\Enums\InboundStatus;
use Andremellow\Feedback\Exceptions\MailGatewayUnavailable;
use Andremellow\Feedback\Models\Conversation;
use Andremellow\Feedback\Services\ConversationService;
use Andremellow\Feedback\Services\InboundMessageService;
use Andremellow\Feedback\Services\ReplyDraftService;
use Andremellow\Feedback\Support\Fingerprint;
use Andremellow\Feedback\Support\MailAddress;
use Andremellow\Feedback\Support\ReplyFilter;
use Andremellow\Feedback\Support\SendingConfiguration;
use Illuminate\Support\Facades\DB;

/**
 * Fetches the content of one message, finds its conversation and decides if the assistant may
 * read it. Anything doubtful stays in the panel.
 */
final readonly class IngestInbound
{
    public function __construct(
        private MailGateway $gateway,
        private AudienceProvider $audience,
        private InboundMessageService $inbound,
        private ConversationService $conversations,
        private ReplyDraftService $drafts,
        private SendingConfiguration $configuration,
        private Fingerprint $fingerprint,
        private ReplyFilter $filter,
        private AbandonInbound $abandon,
    ) {}

    public function handle(int $inboundId): void
    {
        $message = $this->inbound->find($inboundId);

        if ($message?->status !== InboundStatus::Received) {
            return;
        }

        $email = $this->gateway->retrieveReceived($message->provider_email_id);

        if ($email === null) {
            // A new message may take a moment to be readable.
            if (! $this->abandon->handle($inboundId)) {
                throw MailGatewayUnavailable::because('message_not_found');
            }

            return;
        }

        $token = $this->conversationToken($email);
        $conversation = $token === null ? null : $this->conversations->findByReplyToken($token);
        $subjectId = $conversation?->recipient->subject_id;
        $contact = $subjectId === null ? null : $this->audience->contact($subjectId);
        $contactHash = $contact?->email === null ? null : $this->fingerprint->address($contact->email);
        $sender = MailAddress::bare($email->from);
        $senderHash = $sender === null ? null : $this->fingerprint->address($sender);
        $filtered = $email->text === null ? null : $this->filter->filter($email->text);

        DB::transaction(function () use ($message, $email, $conversation, $contactHash, $senderHash, $filtered): void {
            $locked = $conversation === null ? null : $this->conversations->lock($conversation->id);

            // The account was removed: nothing the person writes may be kept any more.
            if ($locked !== null && $locked->recipient->subject_id === null) {
                $this->inbound->settle($message, InboundStatus::Purged, ['conversation_id' => $locked->id]);

                return;
            }

            [$status, $reason] = $this->decide($email, $locked, $contactHash, $senderHash, $filtered);

            $settled = $this->inbound->settle($message, $status, [
                'conversation_id' => $locked?->id,
                'from_hash' => $senderHash,
                'raw_text' => $email->text === null ? null : mb_substr(mb_scrub($email->text, 'UTF-8'), 0, ReplyFilter::MAX_LENGTH),
                'filtered_text' => $filtered,
                'attachment_count' => $email->attachmentCount,
                'hold_reason' => $reason,
            ]);

            if ($settled && $locked !== null && $status !== InboundStatus::IgnoredAuto) {
                // Nobody had read this message when the open text was proposed or approved.
                $this->drafts->markStale($locked->id);
                $this->conversations->received($locked, $message->id, $status === InboundStatus::Released ? ConversationStatus::AwaitingUs : ConversationStatus::NeedsAttention);
            }
        }, attempts: 3);
    }

    /** @return array{InboundStatus, ?HoldReason} */
    private function decide(InboundEmail $email, ?Conversation $conversation, ?string $contactHash, ?string $senderHash, ?string $filtered): array
    {
        return match (true) {
            $email->isAutomatic() => [InboundStatus::IgnoredAuto, null],
            $conversation === null => [InboundStatus::Unmatched, null],
            ! $email->passedDmarc() => [InboundStatus::Held, HoldReason::AuthenticationNotPassed],
            $contactHash === null => [InboundStatus::Held, HoldReason::ContactUnavailable],
            // The address we wrote to also counts: the person may have changed it in the app meanwhile.
            $senderHash === null || ! in_array($senderHash, [$contactHash, $conversation->recipient->address_hash], true) => [InboundStatus::Held, HoldReason::SenderMismatch],
            $filtered === null => [InboundStatus::Held, HoldReason::NoText],
            default => [InboundStatus::Released, null],
        };
    }

    private function conversationToken(InboundEmail $email): ?string
    {
        foreach ($email->recipients() as $address) {
            $token = $this->configuration->replyToken($address);

            if ($token !== null) {
                return $token;
            }
        }

        return null;
    }
}
