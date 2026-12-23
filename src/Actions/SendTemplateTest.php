<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Contracts\MailGateway;
use Andremellow\Feedback\Data\OutboundEmail;
use Andremellow\Feedback\Data\SendResult;
use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Enums\OutboundKind;
use Andremellow\Feedback\Models\TemplateVersion;
use Andremellow\Feedback\Services\AuditService;
use Andremellow\Feedback\Services\QuotaService;
use Andremellow\Feedback\Services\TemplateService;
use Andremellow\Feedback\Support\Administrators;
use Andremellow\Feedback\Support\SendingConfiguration;
use Andremellow\Feedback\Support\TemplateText;
use Andremellow\Feedback\Support\UnsubscribeLink;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Sends one text to the administrator who asks, and to nobody else. It works while sending is off. */
final readonly class SendTemplateTest
{
    public function __construct(
        private TemplateService $templates,
        private Administrators $administrators,
        private SendingConfiguration $configuration,
        private UnsubscribeLink $unsubscribe,
        private QuotaService $quota,
        private MailGateway $gateway,
        private AuditService $audit,
    ) {}

    public function handle(int $versionId): SendResult
    {
        Gate::authorize(FeedbackAbility::Publish);

        $email = $this->email($this->templates->findVersion($versionId));

        DB::transaction(function (): void {
            if (! $this->quota->reserve(OutboundKind::Reply, CarbonImmutable::now())) {
                throw self::refused('limit_reached');
            }
        }, attempts: 3);

        $result = $this->gateway->send($email);
        $this->audit->record(AuditAction::TemplateTested, null, ['version_id' => $versionId, 'result' => $result->outcome->value]);

        return $result;
    }

    private function email(TemplateVersion $version): OutboundEmail
    {
        $address = $this->administrators->current()?->getAttribute('email');
        $problem = match (true) {
            $this->configuration->missing() !== [] => 'not_configured',
            ! is_string($address) || filter_var($address, FILTER_VALIDATE_EMAIL) === false => 'no_address',
            TemplateText::problems($version->subject, $version->body) !== [] => 'incomplete',
            default => null,
        };

        if ($problem !== null) {
            throw self::refused($problem);
        }

        $code = (string) Str::ulid();

        return new OutboundEmail(
            from: $this->configuration->from(),
            to: $address,
            // An answer to a test belongs to no conversation and shows up in the review list.
            replyTo: $this->configuration->replyAddress(str_repeat('0', 32)),
            subject: $version->subject,
            // The link opens the real page, but its code belongs to nobody.
            text: TemplateText::render($version->body, $this->unsubscribe->for($code)),
            idempotencyKey: 'fb-test-'.$code,
        );
    }

    private static function refused(string $problem): ValidationException
    {
        return ValidationException::withMessages(['test' => __("feedback::panel.templates.problems.{$problem}")]);
    }
}
