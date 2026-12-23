<?php

namespace Andremellow\Feedback\Listeners;

use Andremellow\Feedback\Actions\RecordAppMail;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Mail\Events\MessageSent;
use Throwable;

/** Counts mail the app sends through Resend, because the plan limit is shared. */
final readonly class CountAppMail implements ShouldHandleEventsAfterCommit
{
    public function __construct(
        private RecordAppMail $record,
        private Config $config,
        private ExceptionHandler $exceptions,
    ) {}

    public function handle(MessageSent $event): void
    {
        try {
            if ($this->config->get('feedback.quota.count_app_mail') && $this->usesResend((string) ($event->data['mailer'] ?? $this->config->get('mail.default')))) {
                $this->record->handle(count($event->sent->getEnvelope()->getRecipients()));
            }
        } catch (Throwable $exception) {
            // The message already left. Failing here would make the app send it again.
            $this->exceptions->report($exception);
        }
    }

    private function usesResend(string $mailer): bool
    {
        $chosen = $this->config->get('feedback.quota.mailers');

        return is_array($chosen) ? in_array($mailer, $chosen, true) : $this->isResend($mailer);
    }

    /** @param  list<string>  $seen */
    private function isResend(string $mailer, array $seen = []): bool
    {
        if (in_array($mailer, $seen, true)) {
            return false;
        }

        $settings = (array) $this->config->get("mail.mailers.{$mailer}");

        return match ($settings['transport'] ?? null) {
            'resend' => true,
            'smtp' => str_contains(strtolower(($settings['host'] ?? '').' '.($settings['url'] ?? '')), 'smtp.resend.com'),
            // Any of them may have carried the message; counting too much only sends less.
            'failover', 'roundrobin' => collect((array) ($settings['mailers'] ?? []))->contains(fn (string $name): bool => $this->isResend($name, [...$seen, $mailer])),
            default => false,
        };
    }
}
