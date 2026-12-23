<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Services\AuditService;
use Andremellow\Feedback\Services\SettingService;
use Andremellow\Feedback\Support\SendingConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** The switch. While it is off nothing leaves, not even an approved reply. */
final readonly class SetSending
{
    public function __construct(
        private SettingService $settings,
        private SendingConfiguration $configuration,
        private AuditService $audit,
    ) {}

    public function handle(bool $enabled): void
    {
        Gate::authorize(FeedbackAbility::Sending);

        $missing = $enabled ? $this->configuration->missing() : [];

        if ($missing !== []) {
            throw ValidationException::withMessages(['sending' => __('feedback::panel.sending.missing', ['keys' => implode(', ', $missing)])]);
        }

        DB::transaction(function () use ($enabled): void {
            $this->settings->setSending($enabled);
            $this->audit->record($enabled ? AuditAction::SendingEnabled : AuditAction::SendingDisabled);
        }, attempts: 3);
    }
}
