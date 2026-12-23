<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Data\MailNotice;
use Andremellow\Feedback\Enums\SuppressionReason;
use Andremellow\Feedback\Services\OutboundMessageService;
use Andremellow\Feedback\Services\RecipientService;
use Andremellow\Feedback\Services\SuppressionService;
use Andremellow\Feedback\Services\WebhookEventService;
use Andremellow\Feedback\Support\Fingerprint;
use Illuminate\Support\Facades\DB;

/**
 * Handles one signed notice of the provider. Every step can run twice without a second effect,
 * so the notice is only marked as done at the end and a failure halfway is repeated.
 */
final readonly class ReceiveMailNotice
{
    public function __construct(
        private WebhookEventService $events,
        private RegisterInbound $register,
        private OutboundMessageService $messages,
        private RecipientService $recipients,
        private SuppressionService $suppressions,
        private Fingerprint $fingerprint,
    ) {}

    public function handle(string $eventId, MailNotice $notice): void
    {
        if ($this->events->wasProcessed($eventId, $notice->type)) {
            return;
        }

        match ($notice->type) {
            'email.received' => $this->register->handle($notice->emailId, $notice->recipients, $notice->occurredAt),
            'email.delivered' => $this->messages->markDelivered($notice->emailId, $notice->occurredAt),
            'email.bounced' => $this->bounced($notice),
            'email.complained' => $this->block($notice, SuppressionReason::Complained),
            default => null,
        };

        $this->events->markProcessed($eventId);
    }

    private function bounced(MailNotice $notice): void
    {
        // A full mailbox or a slow server is not a reason to stop writing.
        if (! $notice->permanentBounce) {
            return;
        }

        DB::transaction(function () use ($notice): void {
            $this->messages->markBounced($notice->emailId, $notice->occurredAt);
            $this->block($notice, SuppressionReason::Bounced);
        }, attempts: 3);
    }

    /**
     * By address and not by message: it also covers a message whose result was never recorded.
     * The account also sends mail of the app, so addresses unknown to the package are left alone.
     */
    private function block(MailNotice $notice, SuppressionReason $reason): void
    {
        foreach ($notice->recipients as $address) {
            $hash = $this->fingerprint->address($address);

            if ($this->recipients->knowsAddress($hash) || $this->messages->isOurs($notice->emailId)) {
                $this->suppressions->block($hash, $reason);
            }
        }
    }
}
