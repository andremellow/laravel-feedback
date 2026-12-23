<?php

namespace Andremellow\Feedback\Jobs;

use Andremellow\Feedback\Actions\IngestInbound;
use Andremellow\Feedback\Events\FetchInterrupted;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Only reads from the provider, so it may be repeated. What still fails is left to the reconciliation. */
class FetchInbound implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public int $timeout = 60;

    /** Longer than all the attempts together. */
    public int $uniqueFor = 900;

    public function __construct(public int $inboundId) {}

    public function uniqueId(): string
    {
        return (string) $this->inboundId;
    }

    public function handle(IngestInbound $ingest): void
    {
        $ingest->handle($this->inboundId);
    }

    public function failed(?Throwable $exception): void
    {
        event(new FetchInterrupted($this->inboundId));
    }
}
