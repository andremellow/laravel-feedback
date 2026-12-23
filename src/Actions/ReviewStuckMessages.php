<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Enums\OutboundKind;
use Andremellow\Feedback\Jobs\SendOutbound;
use Andremellow\Feedback\Services\OutboundMessageService;
use Andremellow\Feedback\Services\ReplyDraftService;
use Andremellow\Feedback\Support\FeedbackQueue;
use Andremellow\Feedback\Support\SendingConfiguration;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Finds what a dead worker or a lost queue left behind. */
final readonly class ReviewStuckMessages
{
    private const int MINUTES = 10;

    public function __construct(
        private OutboundMessageService $messages,
        private FlagUncertainDelivery $flag,
        private SendingConfiguration $configuration,
        private FeedbackQueue $queue,
        private ReplyDraftService $drafts,
        private CancelOutbound $cancel,
    ) {}

    public function handle(): void
    {
        $now = CarbonImmutable::now();
        $limit = $now->subMinutes(self::MINUTES);

        foreach ($this->messages->sendingSince($limit) as $id) {
            $this->flag->handle($id, 'stuck');
        }

        $windowIsOpen = $this->configuration->windowIsOpen($now);

        foreach ($this->messages->waitingSince($limit) as $message) {
            $reason = match (true) {
                $message->kind === OutboundKind::Automatic => $windowIsOpen ? null : 'outside_sending_hours',
                $message->draft_id !== null && $this->drafts->hasUsableApproval($message->draft_id, $now) => null,
                default => 'approval_expired',
            };

            // Something that always fails before the claim must not be queued forever.
            if ($reason !== null) {
                $this->cancel->handle($message, $reason);

                continue;
            }

            // The claim lets only one of two queued jobs through.
            DB::transaction(function () use ($message): void {
                if ($this->messages->touchPending($message->id)) {
                    $this->queue->push(new SendOutbound($message->id));
                }
            }, attempts: 3);
        }
    }
}
