<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Enums\OutboundStatus;
use Andremellow\Feedback\Services\ConversationService;
use Andremellow\Feedback\Services\OutboundMessageService;
use Andremellow\Feedback\Services\ReplyDraftService;
use Illuminate\Support\Facades\DB;

/** Nobody knows if the message left, so a person decides. It never goes out again by itself. */
final readonly class FlagUncertainDelivery
{
    public function __construct(private OutboundMessageService $messages, private ConversationService $conversations, private ReplyDraftService $drafts) {}

    public function handle(int $outboundId, string $code): void
    {
        DB::transaction(function () use ($outboundId, $code): void {
            $message = $this->messages->find($outboundId);

            if ($message === null) {
                return;
            }

            $conversation = $this->conversations->lock($message->conversation_id);

            if ($this->messages->finish($outboundId, OutboundStatus::NeedsReview, ['failure_code' => $code])) {
                $this->conversations->flag($message->conversation_id);

                if ($message->draft_id !== null) {
                    $this->drafts->markOutdated($message->draft_id, $conversation->last_inbound_id);
                }
            }
        }, attempts: 3);
    }
}
