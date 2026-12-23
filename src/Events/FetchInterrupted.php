<?php

namespace Andremellow\Feedback\Events;

/** The content of a received message could not be fetched after every attempt of the job. */
final readonly class FetchInterrupted
{
    public function __construct(public int $inboundId) {}
}
