<?php

namespace Andremellow\Feedback\Contracts;

use Andremellow\Feedback\Data\InboundEmail;
use Andremellow\Feedback\Data\InboundSummary;
use Andremellow\Feedback\Data\OutboundEmail;
use Andremellow\Feedback\Data\SendResult;
use Andremellow\Feedback\Exceptions\MailGatewayUnavailable;
use Carbon\CarbonImmutable;

/** The only door to the mail provider. Errors never carry an address, a body or a key. */
interface MailGateway
{
    /** Never throws for a provider answer: what is not certain comes back as Unknown. */
    public function send(OutboundEmail $email): SendResult;

    /**
     * Null when the provider does not have the message.
     *
     * @throws MailGatewayUnavailable
     */
    public function retrieveReceived(string $providerEmailId): ?InboundEmail;

    /**
     * @return iterable<InboundSummary>
     *
     * @throws MailGatewayUnavailable
     */
    public function listReceived(CarbonImmutable $from, CarbonImmutable $until): iterable;

    /** @param  array<string, string>  $headers */
    public function verifyWebhook(string $rawBody, array $headers): bool;
}
