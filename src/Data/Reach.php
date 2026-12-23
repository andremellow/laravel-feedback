<?php

namespace Andremellow\Feedback\Data;

use Andremellow\Feedback\Data\Concerns\HoldsPersonalData;
use JsonSerializable;

/** Whether one person can receive the automatic message now. */
final readonly class Reach implements JsonSerializable
{
    use HoldsPersonalData;

    /** @param  array<string, bool>  $attributes */
    private function __construct(
        public ?string $blockedBy,
        public ?Contact $contact = null,
        public ?string $addressHash = null,
        public array $attributes = [],
    ) {}

    public static function blocked(string $reason): self
    {
        return new self($reason);
    }

    /** @param  array<string, bool>  $attributes */
    public static function open(Contact $contact, string $addressHash, array $attributes): self
    {
        return new self(null, $contact, $addressHash, $attributes);
    }
}
