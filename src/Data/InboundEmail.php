<?php

namespace Andremellow\Feedback\Data;

use Andremellow\Feedback\Data\Concerns\HoldsPersonalData;
use JsonSerializable;
use SensitiveParameter;

/** A received message, without its HTML and without its attachments. */
final readonly class InboundEmail implements JsonSerializable
{
    use HoldsPersonalData;

    /**
     * @param  list<string>  $to
     * @param  list<string>  $receivedFor
     * @param  array<string, string>  $headers  Lower case names.
     * @param  array{spf: ?string, dkim: ?string, dmarc: ?string}|null  $authentication
     */
    public function __construct(
        public string $id,
        #[SensitiveParameter] public string $from,
        #[SensitiveParameter] public array $to,
        #[SensitiveParameter] public array $receivedFor,
        #[SensitiveParameter] public ?string $subject,
        #[SensitiveParameter] public ?string $text,
        #[SensitiveParameter] public array $headers = [],
        public ?array $authentication = null,
        public int $attachmentCount = 0,
    ) {}

    /** @return list<string> */
    public function recipients(): array
    {
        return array_values(array_unique([...$this->receivedFor, ...$this->to]));
    }

    public function passedDmarc(): bool
    {
        return ($this->authentication['dmarc'] ?? null) === 'pass';
    }

    public function isAutomatic(): bool
    {
        $autoSubmitted = strtolower(trim($this->headers['auto-submitted'] ?? 'no'));
        $precedence = strtolower(trim($this->headers['precedence'] ?? ''));

        return $autoSubmitted !== 'no'
            || in_array($precedence, ['bulk', 'junk', 'list', 'auto_reply'], true)
            || isset($this->headers['x-autoreply']);
    }
}
