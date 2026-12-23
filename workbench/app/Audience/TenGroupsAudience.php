<?php

namespace Workbench\App\Audience;

use Andremellow\Feedback\Contracts\AudienceProvider;
use Andremellow\Feedback\Data\Contact;
use Andremellow\Feedback\Data\Evaluation;
use Andremellow\Feedback\Data\SegmentDefinition;
use Andremellow\Feedback\Enums\ContactPolicy;
use Carbon\CarbonImmutable;

/** A second app, with ten groups and people kept in memory. It proves the package needs no change. */
class TenGroupsAudience implements AudienceProvider
{
    /** @var array<string, array{segment: string, evaluation: Evaluation, contact: ?Contact, returned: bool}> */
    public static array $people = [];

    /** @var list<array{string, string}> Subjects and segments evaluated, in order. */
    public static array $evaluated = [];

    public static function reset(): void
    {
        self::$people = [];
        self::$evaluated = [];
    }

    /** People are listed newest first, so add the newest one first. */
    public static function add(string $subjectId, string $segment = 'group_1', ?Evaluation $evaluation = null, ?Contact $contact = null, bool $returned = false): void
    {
        self::$people[$subjectId] = [
            'segment' => $segment,
            'evaluation' => $evaluation ?? Evaluation::eligible(),
            'contact' => $contact ?? new Contact("person{$subjectId}@people.example.test", 'pt', 'Planted Name'),
            'returned' => $returned,
        ];
    }

    public function segments(): array
    {
        return array_map(fn (int $n): SegmentDefinition => new SegmentDefinition(
            key: "group_{$n}",
            label: "Group {$n}",
            description: "Accounts in situation {$n}, quiet for more than 15 days.",
            contact: $n === 10 ? ContactPolicy::ReportOnly : ContactPolicy::Email,
            templateKey: $n === 10 ? null : ($n <= 2 ? 'welcome' : "template_{$n}"),
        ), range(1, 10));
    }

    public function candidates(string $segmentKey, CarbonImmutable $now): iterable
    {
        foreach (self::$people as $subjectId => $person) {
            if ($person['segment'] === $segmentKey) {
                yield (string) $subjectId;
            }
        }
    }

    public function evaluate(string $subjectId, string $segmentKey, CarbonImmutable $now): Evaluation
    {
        self::$evaluated[] = [$subjectId, $segmentKey];
        $person = self::$people[$subjectId] ?? null;

        return $person !== null && $person['segment'] === $segmentKey
            ? $person['evaluation']
            : Evaluation::notEligible('outside_group');
    }

    public function contact(string $subjectId): ?Contact
    {
        return self::$people[$subjectId]['contact'] ?? null;
    }

    public function activatedBetween(string $subjectId, string $segmentKey, CarbonImmutable $from, CarbonImmutable $until): bool
    {
        return self::$people[$subjectId]['returned'] ?? false;
    }
}
