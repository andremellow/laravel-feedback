<?php

namespace Andremellow\Feedback\Data;

use Carbon\CarbonImmutable;
use SensitiveParameter;

/** The only moment the token exists in readable form. */
final readonly class IssuedToken
{
    public function __construct(public string $id, #[SensitiveParameter] public string $plainText, public CarbonImmutable $expiresAt) {}
}
