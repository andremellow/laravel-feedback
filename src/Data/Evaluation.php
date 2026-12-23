<?php

namespace Andremellow\Feedback\Data;

use Andremellow\Feedback\Enums\EvaluationOutcome;
use InvalidArgumentException;

final readonly class Evaluation
{
    /**
     * @param  string|null  $reason  Short code, such as "signal_incomplete".
     * @param  array<string, bool>  $attributes  Yes or no cuts for the report, such as ["setup_completed" => true].
     */
    public function __construct(
        public EvaluationOutcome $outcome,
        public ?string $reason = null,
        public array $attributes = [],
    ) {
        if ($reason !== null) {
            Code::assert($reason, 'evaluation reason');
        }

        foreach ($attributes as $name => $value) {
            Code::assert((string) $name, 'report attribute');

            if (! is_bool($value)) {
                throw new InvalidArgumentException("The report attribute {$name} must be true or false.");
            }
        }
    }

    /** @param  array<string, bool>  $attributes */
    public static function eligible(array $attributes = []): self
    {
        return new self(EvaluationOutcome::Eligible, null, $attributes);
    }

    /** @param  array<string, bool>  $attributes */
    public static function notEligible(string $reason, array $attributes = []): self
    {
        return new self(EvaluationOutcome::NotEligible, $reason, $attributes);
    }

    /** @param  array<string, bool>  $attributes */
    public static function reportOnly(string $reason, array $attributes = []): self
    {
        return new self(EvaluationOutcome::ReportOnly, $reason, $attributes);
    }

    public function isEligible(): bool
    {
        return $this->outcome === EvaluationOutcome::Eligible;
    }
}
