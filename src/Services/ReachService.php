<?php

namespace Andremellow\Feedback\Services;

use Andremellow\Feedback\Contracts\AudienceProvider;
use Andremellow\Feedback\Data\Contact;
use Andremellow\Feedback\Data\Reach;
use Andremellow\Feedback\Data\SegmentDefinition;
use Andremellow\Feedback\Support\Fingerprint;
use Carbon\CarbonImmutable;

/** The rule of the app plus the blocks of the package, used when queueing and again right before sending. */
final readonly class ReachService
{
    public function __construct(
        private AudienceProvider $audience,
        private OutboundMessageService $messages,
        private SuppressionService $suppressions,
        private Fingerprint $fingerprint,
    ) {}

    public function check(SegmentDefinition $segment, string $subjectId, CarbonImmutable $now): Reach
    {
        $evaluation = $this->audience->evaluate($subjectId, $segment->key, $now);

        if (! $evaluation->isEligible()) {
            return Reach::blocked($evaluation->reason ?? $evaluation->outcome->value);
        }

        $contact = $this->contact($subjectId);

        if ($contact === null) {
            return Reach::blocked('no_contact');
        }

        $addressHash = $this->fingerprint->address($contact->email);

        return match (true) {
            $this->suppressions->reasonFor($addressHash) !== null => Reach::blocked('suppressed'),
            $this->messages->addressIsTaken($addressHash, $subjectId) => Reach::blocked('already_contacted'),
            default => Reach::open($contact, $addressHash, $evaluation->attributes),
        };
    }

    /** The current contact of the account, or null when there is no usable address. */
    public function contact(string $subjectId): ?Contact
    {
        $contact = $this->audience->contact($subjectId);

        return $contact !== null && filter_var($contact->email, FILTER_VALIDATE_EMAIL) !== false ? $contact : null;
    }
}
