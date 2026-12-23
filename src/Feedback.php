<?php

namespace Andremellow\Feedback;

use Andremellow\Feedback\Actions\ForgetSubject;

/** What the app may ask of the package. */
final readonly class Feedback
{
    public function __construct(private ForgetSubject $forget) {}

    /** Call it when an account is removed. It may run inside the app's own transaction. */
    public function forget(int|string $subjectId): void
    {
        $this->forget->handle((string) $subjectId);
    }
}
