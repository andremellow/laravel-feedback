<?php

namespace Andremellow\Feedback\Data;

use Andremellow\Feedback\Data\Concerns\HoldsPersonalData;
use Carbon\CarbonImmutable;
use JsonSerializable;
use SensitiveParameter;

/** Personal data. Resolved when needed and never stored, logged or returned to a token. */
final readonly class Contact implements JsonSerializable
{
    use HoldsPersonalData;

    public function __construct(
        #[SensitiveParameter] public string $email,
        public ?string $locale = null,
        #[SensitiveParameter] public ?string $firstName = null,
        public ?CarbonImmutable $accountCreatedAt = null,
    ) {}
}
