<?php

namespace Andremellow\Feedback\Data;

use Andremellow\Feedback\Enums\SendOutcome;

final readonly class SendResult
{
    public const string ACCESS_REFUSED = 'access_refused';

    public function __construct(
        public SendOutcome $outcome,
        public ?string $providerMessageId = null,
        public ?string $code = null,
    ) {}

    public static function accepted(string $providerMessageId): self
    {
        return new self(SendOutcome::Accepted, $providerMessageId);
    }

    public static function rejected(string $code): self
    {
        return new self(SendOutcome::Rejected, null, $code);
    }

    public static function notSent(string $code): self
    {
        return new self(SendOutcome::NotSent, null, $code);
    }

    public static function unknown(string $code): self
    {
        return new self(SendOutcome::Unknown, null, $code);
    }
}
