<?php

namespace Andremellow\Feedback\Data;

use Andremellow\Feedback\Data\Concerns\HoldsPersonalData;
use Carbon\CarbonImmutable;
use JsonSerializable;
use SensitiveParameter;

/** What the provider tells us through the webhook. It never brings the content of a message. */
final readonly class MailNotice implements JsonSerializable
{
    use HoldsPersonalData;

    /** @param  list<string>  $recipients */
    public function __construct(
        public string $type,
        public string $emailId,
        #[SensitiveParameter] public array $recipients,
        public CarbonImmutable $occurredAt,
        public bool $permanentBounce = false,
    ) {}
}
