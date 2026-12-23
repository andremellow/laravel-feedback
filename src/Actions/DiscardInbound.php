<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Services\AuditService;
use Andremellow\Feedback\Services\ConversationService;
use Andremellow\Feedback\Services\InboundMessageService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Erases a message that waits for review. The conversation goes on as if it had not arrived. */
final readonly class DiscardInbound
{
    public function __construct(private InboundMessageService $inbound, private ConversationService $conversations, private AuditService $audit) {}

    public function handle(string $inboundCode): void
    {
        Gate::authorize(FeedbackAbility::Approve);

        $message = $this->inbound->findByCode($inboundCode) ?? throw self::gone();

        DB::transaction(function () use ($message): void {
            $conversation = $message->conversation_id === null ? null : $this->conversations->lock($message->conversation_id);

            if (! $this->inbound->discard($message->id)) {
                throw self::gone();
            }

            if ($conversation !== null) {
                $this->conversations->forgetInbound($conversation, $message->id);
                $this->conversations->refreshStatus($conversation);
            }

            $this->audit->record(AuditAction::ReviewResolved, $message->public_code, ['result' => 'discarded']);
        }, attempts: 3);
    }

    private static function gone(): ValidationException
    {
        return ValidationException::withMessages(['inbound' => __('feedback::panel.conversations.problems.inbound_gone')]);
    }
}
