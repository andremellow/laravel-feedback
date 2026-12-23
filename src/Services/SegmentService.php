<?php

namespace Andremellow\Feedback\Services;

use Andremellow\Feedback\Contracts\AudienceProvider;
use Andremellow\Feedback\Data\SegmentDefinition;
use InvalidArgumentException;

/** The groups the app declares, in the order it declares them. */
final readonly class SegmentService
{
    public function __construct(private AudienceProvider $audience) {}

    /** @return array<string, SegmentDefinition> */
    public function all(): array
    {
        $segments = [];

        foreach ($this->audience->segments() as $segment) {
            if (isset($segments[$segment->key])) {
                throw new InvalidArgumentException("Segment {$segment->key} is declared twice.");
            }

            $segments[$segment->key] = $segment;
        }

        return $segments;
    }

    public function find(string $key): ?SegmentDefinition
    {
        return $this->all()[$key] ?? null;
    }
}
