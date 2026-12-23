<?php

namespace Andremellow\Feedback\Jobs;

use Andremellow\Feedback\Actions\DispatchOutbound;
use Andremellow\Feedback\Events\DeliveryInterrupted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** One attempt only: an uncertain result goes to review, never to a second try. */
class SendOutbound implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Above the HTTP limit and below the retry_after of the queue. */
    public int $timeout = 60;

    public bool $failOnTimeout = true;

    public function __construct(public int $outboundId) {}

    public function handle(DispatchOutbound $dispatch): void
    {
        $dispatch->handle($this->outboundId);
    }

    public function failed(?Throwable $exception): void
    {
        event(new DeliveryInterrupted($this->outboundId));
    }
}
