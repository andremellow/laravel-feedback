<?php

namespace Andremellow\Feedback\Events;

/** The job died without recording what happened to the message. */
final readonly class DeliveryInterrupted
{
    public function __construct(public int $outboundId) {}
}
