<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Models\OutboundMessage;
use Andremellow\Feedback\Services\ConversationService;
use Andremellow\Feedback\Services\OutboundMessageService;
use Andremellow\Feedback\Services\ReplyDraftService;
use Illuminate\Support\Facades\DB;

/** Takes a message out of the queue before the provider ever sees it. */
final readonly class CancelOutbound
{
    public function __construct(
        private OutboundMessageService $messages,
        private ConversationService $conversations,
        private ReplyDraftService $drafts,
    ) {}

    public function handle(OutboundMessage $message, string $reason): void
    {
        DB::transaction(function () use ($message, $reason): void {
            $conversation = $this->conversations->lock($message->conversation_id);

            if ($this->messages->cancelPending($message->id, $reason) && $message->draft_id !== null) {
                $this->drafts->reopen($message->draft_id, $conversation->last_inbound_id);
            }
        }, attempts: 3);
    }
}
