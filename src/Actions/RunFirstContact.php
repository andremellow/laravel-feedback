<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Contracts\AudienceProvider;
use Andremellow\Feedback\Data\FirstContactResult;
use Andremellow\Feedback\Data\Reach;
use Andremellow\Feedback\Data\SegmentDefinition;
use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\ContactPolicy;
use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Jobs\SendOutbound;
use Andremellow\Feedback\Models\TemplateVersion;
use Andremellow\Feedback\Services\AuditService;
use Andremellow\Feedback\Services\ConversationService;
use Andremellow\Feedback\Services\OutboundMessageService;
use Andremellow\Feedback\Services\QuotaService;
use Andremellow\Feedback\Services\ReachService;
use Andremellow\Feedback\Services\RecipientService;
use Andremellow\Feedback\Services\SegmentService;
use Andremellow\Feedback\Services\SettingService;
use Andremellow\Feedback\Services\TemplateService;
use Andremellow\Feedback\Support\FeedbackQueue;
use Andremellow\Feedback\Support\SendingConfiguration;
use Andremellow\Feedback\Support\TemplateText;
use Andremellow\Feedback\Support\UnsubscribeLink;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\ValidationException;

/**
 * Queues the one automatic message of each person who fits a group, or only counts them while
 * sending is off. Running it again never writes to the same person twice.
 */
final readonly class RunFirstContact
{
    private const int CHUNK = 200;

    public function __construct(
        private AudienceProvider $audience,
        private SegmentService $segments,
        private ReachService $reach,
        private TemplateService $templates,
        private SettingService $settings,
        private QuotaService $quota,
        private RecipientService $recipients,
        private ConversationService $conversations,
        private OutboundMessageService $messages,
        private SendingConfiguration $configuration,
        private UnsubscribeLink $unsubscribe,
        private FeedbackQueue $queue,
        private AuditService $audit,
    ) {}

    public function handle(?string $segmentKey = null): FirstContactResult
    {
        Gate::authorize(FeedbackAbility::Routine);

        $segments = $this->segments->all();

        if ($segmentKey !== null) {
            $segments = isset($segments[$segmentKey])
                ? [$segmentKey => $segments[$segmentKey]]
                : throw ValidationException::withMessages(['segment_key' => __('feedback::panel.segments.unknown')]);
        }

        $result = $this->run(
            array_filter($segments, fn (SegmentDefinition $segment): bool => $segment->contact === ContactPolicy::Email),
            CarbonImmutable::now(),
        );

        $this->audit->record(AuditAction::FirstContactRun, $segmentKey, [
            'mode' => $result->simulation ? 'simulation' : 'live',
            'count' => $result->count,
            'stopped_by' => $result->stoppedBy,
        ]);

        return $result;
    }

    /** @param  array<string, SegmentDefinition>  $segments */
    private function run(array $segments, CarbonImmutable $now): FirstContactResult
    {
        $live = $this->settings->sendingEnabled();

        if ($live && ! $this->configuration->windowIsOpen($now)) {
            return new FirstContactResult(simulation: false, stoppedBy: 'outside_sending_hours');
        }

        $room = $live ? $this->quota->automaticRoom($now) - $this->messages->waitingAutomatic() : PHP_INT_MAX;
        $count = 0;
        $skipped = [];
        $withoutTemplate = [];
        $seen = [];

        foreach ($segments as $segment) {
            if ($this->templates->published($segment->templateKey)->isEmpty()) {
                $withoutTemplate[] = $segment->key;

                continue;
            }

            foreach (LazyCollection::make(fn () => yield from $this->audience->candidates($segment->key, $now))->chunk(self::CHUNK) as $chunk) {
                $ids = $chunk->map(fn (int|string $id): string => (string) $id)->unique()->values()->all();
                $contacted = $this->messages->contacted($ids);

                foreach ($ids as $id) {
                    if (isset($seen['id:'.$id])) {
                        continue;
                    }

                    $seen['id:'.$id] = true;

                    if ($count >= $room) {
                        return new FirstContactResult(! $live, $count, $skipped, $withoutTemplate, 'daily_limit');
                    }

                    $reach = isset($contacted[$id]) ? Reach::blocked('already_contacted') : $this->reach->check($segment, $id, $now);
                    $version = $reach->contact === null ? null : $this->templates->publishedFor((string) $segment->templateKey, $reach->contact->locale);
                    $reason = match (true) {
                        $reach->blockedBy !== null => $reach->blockedBy,
                        $version === null => 'no_template',
                        isset($seen['address:'.$reach->addressHash]) => 'already_contacted',
                        $live && ! $this->enqueue($segment, $id, $reach, $version) => 'already_contacted',
                        default => null,
                    };

                    if ($reason !== null) {
                        $skipped[$reason] = ($skipped[$reason] ?? 0) + 1;

                        continue;
                    }

                    $seen['address:'.$reach->addressHash] = true;
                    $count++;
                }
            }
        }

        return new FirstContactResult(! $live, $count, $skipped, $withoutTemplate);
    }

    /** Answers false when another run, or another account with the same address, got there first. */
    private function enqueue(SegmentDefinition $segment, string $subjectId, Reach $reach, TemplateVersion $version): bool
    {
        return DB::transaction(function () use ($segment, $subjectId, $reach, $version): bool {
            $recipient = $this->recipients->lockForSubject($subjectId, (string) $reach->addressHash, $reach->contact?->locale);
            $body = TemplateText::render($version->body, $this->unsubscribe->for($recipient->public_code));
            $message = $this->messages->automaticFor($subjectId);

            if ($message === null) {
                $conversation = $this->conversations->open($recipient, $segment->key, $reach->attributes);
                $message = $this->messages->createAutomatic($conversation, $version, $subjectId, (string) $reach->addressHash, $body);

                if ($message === null) {
                    $this->conversations->discard($conversation);

                    return false;
                }
            } elseif ($this->messages->reviveAutomatic($message, $version, $subjectId, (string) $reach->addressHash, $body)) {
                $this->conversations->moveToSegment($message->conversation, $segment->key, $reach->attributes);
            } else {
                return false;
            }

            $this->queue->push(new SendOutbound($message->id));

            return true;
        }, attempts: 3);
    }
}
