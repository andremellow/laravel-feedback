<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Services\InboundMessageService;
use Andremellow\Feedback\Services\OutboundMessageService;
use Andremellow\Feedback\Services\ReplyDraftService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Erases texts older than allowed. The rows stay, without content, for the report. */
final readonly class PurgeContent
{
    public function __construct(
        private InboundMessageService $inbound,
        private OutboundMessageService $messages,
        private ReplyDraftService $drafts,
    ) {}

    public function handle(int $rawDays, int $contentDays): void
    {
        $now = CarbonImmutable::now();
        $raw = $now->subDays(max(1, $rawDays));
        $content = $now->subDays(max(1, $contentDays));

        DB::transaction(function () use ($raw, $content): void {
            $this->inbound->purgeRawBefore($raw);
            $this->inbound->purgeFilteredBefore($content);
            $this->inbound->markEmptyAsPurged($raw);
            $this->messages->purgeBefore($content);
            $this->drafts->purgeBefore($content);
        }, attempts: 3);
    }
}
