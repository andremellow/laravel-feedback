<?php

namespace Andremellow\Feedback\Data;

final readonly class FirstContactResult
{
    /**
     * @param  int  $count  Messages queued, or how many would be when it is a simulation.
     * @param  array<string, int>  $skipped  People by reason.
     * @param  list<string>  $withoutTemplate  Groups left out because no template is published for them.
     * @param  string|null  $stoppedBy  Why it stopped before the end: outside_sending_hours or daily_limit.
     */
    public function __construct(
        public bool $simulation,
        public int $count = 0,
        public array $skipped = [],
        public array $withoutTemplate = [],
        public ?string $stoppedBy = null,
    ) {}
}
