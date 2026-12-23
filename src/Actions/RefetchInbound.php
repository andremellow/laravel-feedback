<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Jobs\FetchInbound;
use Andremellow\Feedback\Services\AuditService;
use Andremellow\Feedback\Services\InboundMessageService;
use Andremellow\Feedback\Support\FeedbackQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Tries again the messages whose content was given up, for example after a refused key was replaced. */
final readonly class RefetchInbound
{
    public function __construct(private InboundMessageService $inbound, private FeedbackQueue $queue, private AuditService $audit) {}

    /** @return int How many are being fetched. */
    public function handle(): int
    {
        Gate::authorize(FeedbackAbility::Approve);

        return DB::transaction(function (): int {
            $ids = $this->inbound->waitAgain();

            foreach ($ids as $id) {
                $this->queue->push(new FetchInbound($id));
            }

            if ($ids->isNotEmpty()) {
                $this->audit->record(AuditAction::InboundRefetched, meta: ['count' => $ids->count()]);
            }

            return $ids->count();
        }, attempts: 3);
    }
}
