<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\SuppressionReason;
use Andremellow\Feedback\Services\AuditService;
use Andremellow\Feedback\Services\RecipientService;
use Andremellow\Feedback\Services\SuppressionService;
use Illuminate\Support\Facades\DB;

/** Blocks the address for good. The signed link is the proof; there is nobody signed in. */
final readonly class Unsubscribe
{
    public function __construct(
        private RecipientService $recipients,
        private SuppressionService $suppressions,
        private AuditService $audit,
    ) {}

    public function handle(string $recipientCode): void
    {
        DB::transaction(function () use ($recipientCode): void {
            $recipient = $this->recipients->findByCode($recipientCode);

            if ($recipient !== null && $this->suppressions->block($recipient->address_hash, SuppressionReason::Unsubscribed)) {
                $this->audit->record(AuditAction::Unsubscribed, $recipient->public_code);
            }
        }, attempts: 3);
    }
}
