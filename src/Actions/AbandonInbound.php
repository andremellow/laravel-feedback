<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Enums\HoldReason;
use Andremellow\Feedback\Enums\InboundStatus;
use Andremellow\Feedback\Services\InboundMessageService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Stops trying to fetch a message after a day and leaves it to a person. */
final readonly class AbandonInbound
{
    public function __construct(private InboundMessageService $inbound) {}

    /** Answers false while it is too early to give up. */
    public function handle(int $inboundId): bool
    {
        $message = $this->inbound->find($inboundId);

        if ($message === null || $message->received_at->gt(CarbonImmutable::now()->subDay())) {
            return false;
        }

        DB::transaction(fn () => $this->inbound->settle($message, InboundStatus::Held, ['hold_reason' => HoldReason::ContentUnavailable]), attempts: 3);

        return true;
    }
}
