<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Contracts\MailGateway;
use Andremellow\Feedback\Jobs\FetchInbound;
use Andremellow\Feedback\Services\InboundMessageService;
use Andremellow\Feedback\Support\FeedbackQueue;
use Carbon\CarbonImmutable;

/** Finds messages whose notice never arrived and content that was never fetched. */
final readonly class ReconcileInbound
{
    private const int MINUTES = 10;

    public function __construct(
        private MailGateway $gateway,
        private RegisterInbound $register,
        private InboundMessageService $inbound,
        private FeedbackQueue $queue,
    ) {}

    public function handle(int $days): void
    {
        $now = CarbonImmutable::now();

        foreach ($this->inbound->waitingSince($now->subMinutes(self::MINUTES)) as $id) {
            $this->queue->push(new FetchInbound($id));
        }

        foreach ($this->gateway->listReceived($now->subDays($days), $now) as $summary) {
            if (! $this->inbound->isRegistered($summary->id)) {
                $this->register->handle($summary->id, $summary->recipients, $summary->receivedAt->min($now));
            }
        }
    }
}
