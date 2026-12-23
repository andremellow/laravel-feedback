<?php

namespace Andremellow\Feedback\Gateways;

use Andremellow\Feedback\Contracts\MailGateway;
use Andremellow\Feedback\Data\InboundEmail;
use Andremellow\Feedback\Data\InboundSummary;
use Andremellow\Feedback\Data\OutboundEmail;
use Andremellow\Feedback\Data\SendResult;
use Andremellow\Feedback\Exceptions\MailGatewayUnavailable;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Resend\WebhookSignature;
use SensitiveParameter;
use Throwable;

/**
 * Talks to Resend through Laravel's HTTP client. The SDK is used only for the webhook
 * signature: its client has no time limit and hides whether a message may have left.
 */
final readonly class ResendMailGateway implements MailGateway
{
    private const string BASE_URL = 'https://api.resend.com';

    /** Longer than this and the job could be killed before the answer is recorded. */
    private const int MAX_TIMEOUT = 30;

    private const int MAX_PAGES = 200;

    public function __construct(private Http $http, private Config $config) {}

    public function send(OutboundEmail $email): SendResult
    {
        $key = $this->config->get('feedback.resend.send_key');

        if (! is_string($key) || $key === '') {
            return SendResult::notSent('missing_send_key');
        }

        try {
            $response = $this->client($key)
                ->withHeader('Idempotency-Key', $email->idempotencyKey)
                ->post('/emails', [
                    'from' => $email->from,
                    'to' => [$email->to],
                    'reply_to' => $email->replyTo,
                    'subject' => $email->subject,
                    'text' => $email->text,
                    'headers' => $email->headers,
                ]);
        } catch (ConnectionException) {
            return SendResult::unknown('connection');
        }

        return $this->classify($response);
    }

    public function retrieveReceived(string $providerEmailId): ?InboundEmail
    {
        $response = $this->read('/emails/receiving/'.rawurlencode($providerEmailId));

        if ($response->notFound()) {
            return null;
        }

        $data = $this->object($response);

        return new InboundEmail(
            id: $providerEmailId,
            from: self::text($data['from'] ?? null) ?? '',
            to: self::addresses($data['to'] ?? null),
            receivedFor: self::addresses($data['received_for'] ?? null),
            subject: self::text($data['subject'] ?? null),
            text: self::text($data['text'] ?? null),
            headers: self::headers($data['headers'] ?? null),
            authentication: self::authentication($data['authentication'] ?? null),
            attachmentCount: is_array($data['attachments'] ?? null) ? count($data['attachments']) : 0,
        );
    }

    public function listReceived(CarbonImmutable $from, CarbonImmutable $until): iterable
    {
        $after = null;

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $data = $this->object($this->read('/emails/receiving', array_filter([
                'limit' => 100,
                'start_date' => $from->utc()->toIso8601ZuluString(),
                'end_date' => $until->utc()->toIso8601ZuluString(),
                'after' => $after,
            ])));

            $rows = $data['data'] ?? null;

            if (! is_array($rows)) {
                throw MailGatewayUnavailable::because('unexpected_answer');
            }

            foreach ($rows as $row) {
                $id = is_array($row) ? self::text($row['id'] ?? null) : null;

                if ($id === null) {
                    throw MailGatewayUnavailable::because('unexpected_answer');
                }

                $after = $id;

                yield new InboundSummary(
                    $id,
                    array_values(array_unique([...self::addresses($row['received_for'] ?? null), ...self::addresses($row['to'] ?? null), ...self::addresses($row['cc'] ?? null), ...self::addresses($row['bcc'] ?? null)])),
                    self::date($row['created_at'] ?? null),
                );
            }

            if (($data['has_more'] ?? false) !== true || $rows === []) {
                return;
            }
        }

        throw MailGatewayUnavailable::because('too_many_pages');
    }

    public function verifyWebhook(string $rawBody, array $headers): bool
    {
        $secret = $this->config->get('feedback.resend.webhook_secret');

        // An empty or malformed secret would become a key anyone can guess.
        if (! is_string($secret) || strlen((string) base64_decode(preg_replace('/\Awhsec_/', '', $secret) ?? '', true)) < 16) {
            return false;
        }

        try {
            return WebhookSignature::verify($rawBody, $headers, $secret);
        } catch (Throwable) {
            return false;
        }
    }

    private function classify(Response $response): SendResult
    {
        $id = self::text($response->json('id'));

        return match (true) {
            $response->successful() && $id !== null => SendResult::accepted($id),
            $response->status() === 429 => SendResult::notSent($this->errorCode($response)),
            // Our key or our domain, never the person: they keep their one message for when it is fixed.
            in_array($response->status(), [401, 403], true) => SendResult::notSent(SendResult::ACCESS_REFUSED),
            in_array($response->status(), [408, 409, 425], true) => SendResult::unknown($this->errorCode($response)),
            $response->clientError() => SendResult::rejected($this->errorCode($response)),
            default => SendResult::unknown($this->errorCode($response)),
        };
    }

    /** The error name of Resend is a fixed code. Its message is not read: it may repeat an address. */
    private function errorCode(Response $response): string
    {
        $name = $response->json('name');

        return is_string($name) && preg_match('/\A[a-z_]{1,60}\z/', $name) === 1 ? $name : 'http_'.$response->status();
    }

    /** @param  array<string, mixed>  $query */
    private function read(string $path, array $query = []): Response
    {
        $key = $this->config->get('feedback.resend.read_key');

        if (! is_string($key) || $key === '') {
            throw MailGatewayUnavailable::because('missing_read_key');
        }

        try {
            $response = $this->client($key)->get($path, $query);
        } catch (ConnectionException) {
            throw MailGatewayUnavailable::because('connection');
        }

        if (! $response->successful() && ! $response->notFound()) {
            throw MailGatewayUnavailable::because($this->errorCode($response));
        }

        return $response;
    }

    private function client(#[SensitiveParameter] string $key): PendingRequest
    {
        $timeout = min(self::MAX_TIMEOUT, max(1, (int) $this->config->get('feedback.resend.timeout')));

        return $this->http->baseUrl(self::BASE_URL)
            ->withToken($key)
            ->acceptJson()
            ->asJson()
            ->withoutRedirecting()
            ->connectTimeout(min(5, $timeout))
            ->timeout($timeout);
    }

    /** @return array<string, mixed> */
    private function object(Response $response): array
    {
        $data = $response->json();

        return is_array($data) && $response->successful() ? $data : throw MailGatewayUnavailable::because('unexpected_answer');
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function date(mixed $value): CarbonImmutable
    {
        try {
            return CarbonImmutable::parse(self::text($value) ?? throw MailGatewayUnavailable::because('unexpected_answer'));
        } catch (Throwable) {
            throw MailGatewayUnavailable::because('unexpected_answer');
        }
    }

    /** @return list<string> */
    private static function addresses(mixed $value): array
    {
        return array_values(array_filter(is_array($value) ? $value : [$value], fn (mixed $address): bool => is_string($address) && $address !== ''));
    }

    /** @return array<string, string> */
    private static function headers(mixed $value): array
    {
        $headers = [];

        foreach (is_array($value) ? $value : [] as $name => $content) {
            $headers[strtolower((string) $name)] = is_scalar($content) ? (string) $content : '';
        }

        return $headers;
    }

    /** @return array{spf: ?string, dkim: ?string, dmarc: ?string}|null */
    private static function authentication(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        return ['spf' => self::text($value['spf'] ?? null), 'dkim' => self::text($value['dkim'] ?? null), 'dmarc' => self::text($value['dmarc'] ?? null)];
    }
}
