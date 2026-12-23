<?php

namespace Andremellow\Feedback\Listeners;

use Andremellow\Feedback\Actions\FlagUncertainDelivery;
use Andremellow\Feedback\Events\DeliveryInterrupted;

final readonly class FlagInterruptedDelivery
{
    public function __construct(private FlagUncertainDelivery $flag) {}

    public function handle(DeliveryInterrupted $event): void
    {
        $this->flag->handle($event->outboundId, 'job_failed');
    }
}
