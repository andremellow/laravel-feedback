<?php

namespace Andremellow\Feedback\Data;

use Andremellow\Feedback\Enums\ContactPolicy;
use InvalidArgumentException;

final readonly class SegmentDefinition
{
    /**
     * @param  string  $description  The rule in words. The assistant reads it through the MCP, so it must be fixed text without personal data.
     * @param  string|null  $templateKey  Required when the segment is contacted. Segments may share one.
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $description,
        public ContactPolicy $contact = ContactPolicy::ReportOnly,
        public ?string $templateKey = null,
    ) {
        Code::assert($key, 'segment key');
        self::assertPublicText($label, "label of segment {$key}");
        self::assertPublicText($description, "description of segment {$key}");

        if ($templateKey !== null) {
            Code::assert($templateKey, "template key of segment {$key}");
        }

        if ($contact === ContactPolicy::Email && $templateKey === null) {
            throw new InvalidArgumentException("Segment {$key} is contacted by email and needs a template key.");
        }
    }

    private static function assertPublicText(string $text, string $what): void
    {
        if (trim($text) === '') {
            throw new InvalidArgumentException("The {$what} is required.");
        }

        if (preg_match('/@|https?:|www\.|\d(?:[\s().+-]*\d){7,}/iu', $text) !== 0) {
            throw new InvalidArgumentException("The {$what} cannot contain an email address, a link or a long number.");
        }
    }
}
