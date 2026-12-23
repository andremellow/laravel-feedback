<?php

namespace Andremellow\Feedback\Support;

use Andremellow\Feedback\Services\ConversationService;
use Andremellow\Feedback\Services\InboundMessageService;
use Andremellow\Feedback\Services\OutboundMessageService;
use Andremellow\Feedback\Services\QuotaService;
use Andremellow\Feedback\Services\ReplyDraftService;
use Andremellow\Feedback\Services\SettingService;
use Carbon\CarbonImmutable;

/** The state of the package in counts, for the panel and for the assistant. */
final readonly class FeedbackOverview
{
    public function __construct(
        private SettingService $settings,
        private QuotaService $quota,
        private OutboundMessageService $messages,
        private InboundMessageService $inbound,
        private ConversationService $conversations,
        private ReplyDraftService $drafts,
    ) {}

    /** @return array<string, mixed> */
    public function read(CarbonImmutable $now): array
    {
        return [
            'sending_enabled' => $this->settings->sendingEnabled(),
            'waiting' => [
                'conversations' => $this->conversations->countAwaitingReply(),
                'proposals' => $this->drafts->countProposed(),
            ],
            'review' => [
                'uncertain_sends' => $this->messages->countUncertain(),
                ...$this->inbound->countForReview(),
            ],
            'automatic_room_today' => max(0, $this->quota->automaticRoom($now) - $this->messages->waitingAutomatic()),
            'quota' => ['used' => $this->quota->usage($now), 'limits' => $this->quota->ceilings()],
            'quota_alert' => $this->quota->needsAttention($now),
        ];
    }
}
