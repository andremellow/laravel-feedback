<?php

use Andremellow\Feedback\Data\OutboundEmail;
use Andremellow\Feedback\Enums\SendOutcome;
use Andremellow\Feedback\Exceptions\MailGatewayUnavailable;
use Andremellow\Feedback\Gateways\ResendMailGateway;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function gateway(): ResendMailGateway
{
    return app(ResendMailGateway::class);
}

function anEmail(): OutboundEmail
{
    return new OutboundEmail('Ana <hello@reply.example.test>', 'person@people.example.test', 'r-1@reply.example.test', 'Oi', 'Texto', 'fb-1', ['List-Unsubscribe' => '<https://example.test>']);
}

/*
 * The package departs from the Mailable rule of the house for exactly these guarantees:
 * the key against duplicates, the time limit and the difference between refused and unknown.
 */
it('sends once with the idempotency key, the time limit and the sending key', function () {
    $sent = [];
    Http::fake(function (Request $request, array $options) use (&$sent) {
        $sent[] = [$request, $options];

        return Http::response(['id' => 'provider-1']);
    });

    $result = gateway()->send(anEmail());
    [$request, $options] = $sent[0];

    expect($sent)->toHaveCount(1)
        ->and($result)->outcome->toBe(SendOutcome::Accepted)->providerMessageId->toBe('provider-1')
        ->and($request->header('Idempotency-Key'))->toBe(['fb-1'])
        ->and($request->header('Authorization'))->toBe(['Bearer re_send_test'])
        ->and($request->data())->toBe(['from' => 'Ana <hello@reply.example.test>', 'to' => ['person@people.example.test'], 'reply_to' => 'r-1@reply.example.test', 'subject' => 'Oi', 'text' => 'Texto', 'headers' => ['List-Unsubscribe' => '<https://example.test>']])
        ->and($options)->timeout->toBe(15)->allow_redirects->toBeFalse();
});

it('tells what is certain from what is not', function (int $status, array $body, SendOutcome $outcome, ?string $code) {
    Http::fake(['*' => Http::response($body, $status)]);

    expect(gateway()->send(anEmail()))->outcome->toBe($outcome)->code->toBe($code);
    Http::assertSentCount(1);
})->with([
    'validation' => [422, ['name' => 'validation_error', 'message' => 'person@people.example.test'], SendOutcome::Rejected, 'validation_error'],
    'bad key' => [403, ['name' => 'suspended_api_key'], SendOutcome::NotSent, 'access_refused'],
    'domain not verified' => [403, ['name' => 'validation_error'], SendOutcome::NotSent, 'access_refused'],
    'removed key' => [401, ['name' => 'validation_error'], SendOutcome::NotSent, 'access_refused'],
    'strange code' => [400, ['name' => 'person@people.example.test'], SendOutcome::Rejected, 'http_400'],
    'rate limit' => [429, ['name' => 'rate_limit_exceeded'], SendOutcome::NotSent, 'rate_limit_exceeded'],
    'daily quota' => [429, ['name' => 'daily_quota_exceeded'], SendOutcome::NotSent, 'daily_quota_exceeded'],
    'same key running' => [409, ['name' => 'concurrent_idempotent_requests'], SendOutcome::Unknown, 'concurrent_idempotent_requests'],
    'request timed out' => [408, ['name' => 'request_timeout'], SendOutcome::Unknown, 'request_timeout'],
    'too early' => [425, ['name' => 'too_early'], SendOutcome::Unknown, 'too_early'],
    'provider down' => [503, [], SendOutcome::Unknown, 'http_503'],
    'no id' => [200, [], SendOutcome::Unknown, 'http_200'],
    'redirect' => [302, [], SendOutcome::Unknown, 'http_302'],
]);

it('does not know what happened after a timeout', function () {
    Http::fake(fn () => throw new ConnectionException('Timed out sending to person@people.example.test'));

    expect(gateway()->send(anEmail()))->outcome->toBe(SendOutcome::Unknown)->code->toBe('connection');
});

it('sends nothing without a key', function () {
    config(['feedback.resend.send_key' => null]);
    Http::fake();

    expect(gateway()->send(anEmail())->outcome)->toBe(SendOutcome::NotSent);
    Http::assertNothingSent();
});

it('reads a received message without its HTML', function () {
    Http::fake(['api.resend.com/emails/receiving/abc' => Http::response([
        'id' => 'abc', 'from' => 'Ana <ana@people.example.test>', 'to' => ['r-1@reply.example.test'], 'received_for' => ['r-1@reply.example.test'],
        'subject' => 'Re: Oi', 'text' => 'Foi bom', 'html' => '<b>Foi bom</b>', 'headers' => ['Auto-Submitted' => 'auto-replied'],
        'authentication' => ['spf' => 'pass', 'dkim' => 'pass', 'dmarc' => 'pass'], 'attachments' => [['id' => 1], ['id' => 2]],
    ])]);

    $email = gateway()->retrieveReceived('abc');

    expect($email)->text->toBe('Foi bom')->attachmentCount->toBe(2)
        ->and($email->passedDmarc())->toBeTrue()
        ->and($email->isAutomatic())->toBeTrue()
        ->and(get_object_vars($email))->not->toHaveKey('html');
    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer re_read_test'));
});

it('treats missing authentication as not passed', function (mixed $authentication) {
    Http::fake(['*' => Http::response(['id' => 'abc', 'from' => 'a', 'authentication' => $authentication])]);

    expect(gateway()->retrieveReceived('abc')->passedDmarc())->toBeFalse();
})->with([[null], [[]], [['dmarc' => 'fail']], [['dmarc' => 'gray']], [['dmarc' => 'PASS ']], [['spf' => 'pass', 'dkim' => 'pass']], ['pass']]);

it('answers null when the message is gone', function () {
    Http::fake(['*' => Http::response(['name' => 'not_found'], 404)]);

    expect(gateway()->retrieveReceived('abc'))->toBeNull();
});

it('goes through every page of received mail', function () {
    Http::fakeSequence()
        ->push(['has_more' => true, 'data' => [['id' => 'a', 'to' => ['r-1@reply.example.test'], 'created_at' => '2026-12-22T10:00:00Z']]])
        ->push(['has_more' => false, 'data' => [['id' => 'b', 'to' => ['x@other.example.test'], 'created_at' => '2026-12-22 09:00:00+00']]]);

    $rows = iterator_to_array(gateway()->listReceived(CarbonImmutable::parse('2026-12-19'), CarbonImmutable::parse('2026-12-22')), false);

    expect(array_map(fn ($row) => $row->id, $rows))->toBe(['a', 'b']);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'after=a'));
});

it('never repeats what the provider said in an error', function (int $status, mixed $body) {
    Http::fake(['*' => Http::response($body, $status)]);

    try {
        iterator_to_array(gateway()->listReceived(now()->toImmutable(), now()->toImmutable()));
        $this->fail('No error.');
    } catch (MailGatewayUnavailable $exception) {
        expect($exception->getMessage())->not->toContain('person@')->not->toContain('re_read');
    }
})->with([[500, ['message' => 'person@people.example.test']], [200, ['data' => 'person@people.example.test']], [200, ['data' => [['to' => 'person@people.example.test']]]]]);

it('accepts only a fresh notice with the right signature', function () {
    $sign = fn (string $body, int $time, string $secret): array => [
        'svix-id' => 'msg_1', 'svix-timestamp' => (string) $time,
        'svix-signature' => 'v1,'.base64_encode(hash_hmac('sha256', "msg_1.{$time}.{$body}", $secret, true)),
    ];
    $secret = str_repeat('s', 24);

    expect(gateway()->verifyWebhook('{}', $sign('{}', time(), $secret)))->toBeTrue()
        ->and(gateway()->verifyWebhook('{"a":1}', $sign('{}', time(), $secret)))->toBeFalse()
        ->and(gateway()->verifyWebhook('{}', $sign('{}', time() - 301, $secret)))->toBeFalse()
        ->and(gateway()->verifyWebhook('{}', $sign('{}', time(), 'other')))->toBeFalse()
        ->and(gateway()->verifyWebhook('{}', []))->toBeFalse();

    foreach ([null, '', 'whsec_', 'whsec_YQ=='] as $weak) {
        config(['feedback.resend.webhook_secret' => $weak]);
        expect(gateway()->verifyWebhook('{}', $sign('{}', time(), '')))->toBeFalse();
    }
});
