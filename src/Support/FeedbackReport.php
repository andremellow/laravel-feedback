<?php

namespace Andremellow\Feedback\Support;

use Andremellow\Feedback\Contracts\AudienceProvider;
use Andremellow\Feedback\Enums\EvaluationOutcome;
use Andremellow\Feedback\Services\OutboundMessageService;
use Andremellow\Feedback\Services\SegmentService;
use Andremellow\Feedback\Services\SuppressionService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Counts by group and by the yes or no cuts of the app. It evaluates every candidate, so the
 * answer is kept for some minutes. Only counts and codes ever enter the cache.
 */
final readonly class FeedbackReport
{
    public const string CACHE_KEY = 'feedback:report';

    private const int MINUTES = 5;

    private const int RETURN_DAYS = 7;

    private const array EMPTY = [
        'eligible' => 0, 'report_only' => [], 'not_eligible' => [],
        'contacted' => 0, 'delivered' => 0, 'bounced' => 0, 'replied' => 0, 'unsubscribed' => 0, 'returned' => 0,
    ];

    public function __construct(
        private AudienceProvider $audience,
        private SegmentService $segments,
        private OutboundMessageService $messages,
        private SuppressionService $suppressions,
        private Cache $cache,
    ) {}

    /** @return array{measured_at: string, groups: array<string, array<string, mixed>>} */
    public function read(CarbonImmutable $now): array
    {
        return $this->cache->remember(self::CACHE_KEY, $now->addMinutes(self::MINUTES), fn (): array => [
            'measured_at' => $now->toIso8601ZuluString(),
            'groups' => $this->measure($now),
        ]);
    }

    /** @return array<string, array<string, mixed>> */
    private function measure(CarbonImmutable $now): array
    {
        $segments = $this->segments->all();
        $groups = array_map(fn (): array => [...self::EMPTY, 'by' => []], $segments);

        foreach (array_keys($segments) as $key) {
            foreach ($this->audience->candidates($key, $now) as $subjectId) {
                $evaluation = $this->audience->evaluate((string) $subjectId, $key, $now);
                self::add($groups[$key], $evaluation->attributes, $evaluation->outcome->value, $evaluation->outcome === EvaluationOutcome::Eligible ? null : $evaluation->reason ?? 'other');
            }
        }

        foreach ($this->messages->sentAutomatic()->chunk(200) as $messages) {
            $unsubscribed = $this->suppressions->unsubscribedAmong($messages->pluck('conversation.recipient.address_hash')->unique()->values()->all());

            foreach ($messages as $message) {
                $conversation = $message->conversation;
                $key = $conversation->segment_key;
                // A group the app no longer declares keeps its history.
                $groups[$key] ??= [...self::EMPTY, 'by' => []];
                $sentAt = $message->sent_at ?? $message->created_at->toImmutable();
                $results = array_keys(array_filter([
                    'contacted' => true,
                    'delivered' => $message->delivered_at !== null,
                    'bounced' => $message->bounced_at !== null,
                    'replied' => $conversation->last_inbound_id !== null,
                    'unsubscribed' => isset($unsubscribed[$conversation->recipient->address_hash]),
                    'returned' => isset($segments[$key]) && $conversation->recipient->subject_id !== null
                        && $this->audience->activatedBetween($conversation->recipient->subject_id, $key, $sentAt, $sentAt->addDays(self::RETURN_DAYS)->min($now)),
                ]));

                foreach ($results as $result) {
                    self::add($groups[$key], $conversation->report_attributes ?? [], $result);
                }
            }
        }

        return $groups;
    }

    /**
     * @param  array<string, mixed>  $group
     * @param  array<string, bool>  $attributes
     */
    private static function add(array &$group, array $attributes, string $counter, ?string $reason = null): void
    {
        self::increment($group, $counter, $reason);

        foreach ($attributes as $name => $value) {
            $group['by'][$name] ??= ['yes' => self::EMPTY, 'no' => self::EMPTY];
            self::increment($group['by'][$name][$value ? 'yes' : 'no'], $counter, $reason);
        }
    }

    /** @param  array<string, mixed>  $counters */
    private static function increment(array &$counters, string $counter, ?string $reason): void
    {
        if ($reason === null) {
            $counters[$counter]++;
        } else {
            $counters[$counter][$reason] = ($counters[$counter][$reason] ?? 0) + 1;
        }
    }
}
