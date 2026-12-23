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

/** An administrator read a held message and says it is from the person: the assistant may read its filtered text. */
final readonly class ReleaseInbound
{
    public function __construct(private InboundMessageService $inbound, private ConversationService $conversations, private AuditService $audit) {}

    public function handle(string $inboundCode): void
    {
        Gate::authorize(FeedbackAbility::Approve);

        $message = $this->inbound->findByCode($inboundCode);

        if ($message?->conversation_id === null) {
            throw self::gone();
        }

        DB::transaction(function () use ($message): void {
            $conversation = $this->conversations->lock($message->conversation_id);

            if (! $this->inbound->release($message->id)) {
                throw self::gone();
            }

            $this->conversations->refreshStatus($conversation);
            $this->audit->record(AuditAction::InboundReleased, $message->public_code);
        }, attempts: 3);
    }

    private static function gone(): ValidationException
    {
        return ValidationException::withMessages(['inbound' => __('feedback::panel.conversations.problems.inbound_gone')]);
    }
}
