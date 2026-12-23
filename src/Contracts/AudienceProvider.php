<?php

namespace Andremellow\Feedback\Contracts;

use Andremellow\Feedback\Data\Contact;
use Andremellow\Feedback\Data\Evaluation;
use Andremellow\Feedback\Data\SegmentDefinition;
use Carbon\CarbonImmutable;

/**
 * The only class an app has to write: who belongs to each group and how to reach them.
 * Nothing it returns besides segment texts, codes and counts leaves the package through the MCP.
 */
interface AudienceProvider
{
    /** @return list<SegmentDefinition> */
    public function segments(): array;

    /**
     * Ids that may belong to the segment, newest account first, in stable order.
     *
     * @return iterable<string>
     */
    public function candidates(string $segmentKey, CarbonImmutable $now): iterable;

    /** Called again right before every send. When the signal is unsure, answer ReportOnly. */
    public function evaluate(string $subjectId, string $segmentKey, CarbonImmutable $now): Evaluation;

    /** Resolved only at send or panel display time; never persisted as plain text. */
    public function contact(string $subjectId): ?Contact;

    /** Did the account come back, by this segment's measure? Used only in the report. */
    public function activatedBetween(string $subjectId, string $segmentKey, CarbonImmutable $from, CarbonImmutable $until): bool;
}
