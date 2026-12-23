<?php

namespace Andremellow\Feedback\Http\Requests;

use Andremellow\Feedback\Contracts\MailGateway;
use Andremellow\Feedback\Data\MailNotice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Throwable;

class MailWebhookRequest extends FormRequest
{
    public function authorize(MailGateway $gateway): bool
    {
        return $gateway->verifyWebhook($this->getContent(), array_map(
            fn (string $name): string => (string) $this->header($name),
            ['svix-id' => 'svix-id', 'svix-timestamp' => 'svix-timestamp', 'svix-signature' => 'svix-signature'],
        ));
    }

    /**
     * None on purpose: an error would make the provider repeat a notice we will never understand.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [];
    }

    public function eventId(): string
    {
        return (string) $this->header('svix-id');
    }

    /** Null for a notice without the fields every message notice has. */
    public function notice(): ?MailNotice
    {
        $type = $this->json('type');
        $emailId = $this->json('data.email_id');

        if (! is_string($type) || strlen($type) > 64 || ! is_string($emailId) || $emailId === '' || strlen($emailId) > 255) {
            return null;
        }

        return new MailNotice(
            type: $type,
            emailId: $emailId,
            recipients: array_values(array_unique(array_filter(
                [...(array) $this->json('data.received_for'), ...(array) $this->json('data.to'), ...(array) $this->json('data.cc'), ...(array) $this->json('data.bcc')],
                is_string(...),
            ))),
            occurredAt: $this->occurredAt(),
            permanentBounce: $this->json('data.bounce.type') === 'Permanent',
        );
    }

    protected function failedAuthorization(): never
    {
        throw new BadRequestHttpException;
    }

    private function occurredAt(): CarbonImmutable
    {
        $now = CarbonImmutable::now();

        try {
            $date = $this->json('data.created_at') ?? $this->json('created_at');

            return is_string($date) && $date !== '' ? CarbonImmutable::parse($date)->utc()->min($now) : $now;
        } catch (Throwable) {
            return $now;
        }
    }
}
