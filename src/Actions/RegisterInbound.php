<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Jobs\FetchInbound;
use Andremellow\Feedback\Services\InboundMessageService;
use Andremellow\Feedback\Services\QuotaService;
use Andremellow\Feedback\Support\FeedbackQueue;
use Andremellow\Feedback\Support\SendingConfiguration;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/** Notes that a message arrived, counts it once in the quota and asks for its content. */
final readonly class RegisterInbound
{
    public function __construct(
        private InboundMessageService $inbound,
        private QuotaService $quota,
        private SendingConfiguration $configuration,
        private FeedbackQueue $queue,
    ) {}

    /** @param  list<string>  $recipients */
    public function handle(string $providerEmailId, #[SensitiveParameter] array $recipients, CarbonImmutable $receivedAt): void
    {
        // The account may receive mail of other domains, which is none of our business.
        if (array_filter($recipients, $this->configuration->isReplyAddress(...)) === []) {
            return;
        }

        DB::transaction(function () use ($providerEmailId, $receivedAt): void {
            if ($this->inbound->register($providerEmailId, $receivedAt)) {
                $this->quota->record(1, $receivedAt, inbound: true);
            }
        }, attempts: 3);

        $waiting = $this->inbound->waitingFor($providerEmailId);

        if ($waiting !== null) {
            $this->queue->push(new FetchInbound($waiting));
        }
    }
}
