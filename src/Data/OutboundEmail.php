<?php

namespace Andremellow\Feedback\Data;

use Andremellow\Feedback\Data\Concerns\HoldsPersonalData;
use JsonSerializable;
use SensitiveParameter;

final readonly class OutboundEmail implements JsonSerializable
{
    use HoldsPersonalData;

    /** @param  array<string, string>  $headers */
    public function __construct(
        public string $from,
        #[SensitiveParameter] public string $to,
        #[SensitiveParameter] public string $replyTo,
        public string $subject,
        #[SensitiveParameter] public string $text,
        public string $idempotencyKey,
        #[SensitiveParameter] public array $headers = [],
    ) {}
}
