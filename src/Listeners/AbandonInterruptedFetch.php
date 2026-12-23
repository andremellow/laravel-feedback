<?php

namespace Andremellow\Feedback\Listeners;

use Andremellow\Feedback\Actions\AbandonInbound;
use Andremellow\Feedback\Events\FetchInterrupted;

final readonly class AbandonInterruptedFetch
{
    public function __construct(private AbandonInbound $abandon) {}

    public function handle(FetchInterrupted $event): void
    {
        $this->abandon->handle($event->inboundId);
    }
}
