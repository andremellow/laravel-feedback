<?php

namespace Andremellow\Feedback\Data;

use Andremellow\Feedback\Data\Concerns\HoldsPersonalData;
use Carbon\CarbonImmutable;
use JsonSerializable;
use SensitiveParameter;

final readonly class InboundSummary implements JsonSerializable
{
    use HoldsPersonalData;

    /** @param  list<string>  $recipients  Every address the message was delivered for. */
    public function __construct(
        public string $id,
        #[SensitiveParameter] public array $recipients,
        public CarbonImmutable $receivedAt,
    ) {}
}
