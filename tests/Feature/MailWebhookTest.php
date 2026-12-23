<?php

use Andremellow\Feedback\Enums\InboundStatus;
use Andremellow\Feedback\Enums\OutboundStatus;
use Andremellow\Feedback\Enums\SuppressionReason;
use Andremellow\Feedback\Jobs\FetchInbound;
use Andremellow\Feedback\Models\InboundMessage;
use Andremellow\Feedback\Models\OutboundMessage;
use Andremellow\Feedback\Models\QuotaCounter;
use Andremellow\Feedback\Models\Recipient;
use Andremellow\Feedback\Models\Suppression;
use Andremellow\Feedback\Models\WebhookEvent;
use Andremellow\Feedback\Support\Fingerprint;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\Queue;

beforeEach(fn () => Queue::fake());

/** @return array<string, int> */
function counted(): array
{
    return QuotaCounter::query()->get()->mapWithKeys(fn (QuotaCounter $row) => [$row->kind->value.':'.strlen($row->period) => $row->count])->all();
}

it('refuses a notice without a valid signature', function (array $headers) {
    $body = '{"type":"email.received","data":{"email_id":"email-1","to":["r-1@reply.example.test"]}}';

    postNotice($body, $headers)->assertBadRequest();
    expect(WebhookEvent::query()->count())->toBe(0)->and(InboundMessage::query()->count())->toBe(0);
    Queue::assertNothingPushed();
})->with([
    'none' => [[]],
    'wrong' => [['svix-id' => 'msg_1', 'svix-timestamp' => (string) time(), 'svix-signature' => 'v1,'.base64_encode(str_repeat('x', 32))]],
    'old' => fn () => (function () {
        $time = (string) (time() - 3600);
        $body = '{"type":"email.received","data":{"email_id":"email-1","to":["r-1@reply.example.test"]}}';

        return ['svix-id' => 'msg_1', 'svix-timestamp' => $time, 'svix-signature' => 'v1,'.base64_encode(hash_hmac('sha256', "msg_1.{$time}.{$body}", str_repeat('s', 24), true))];
    })(),
]);

it('refuses everything while the secret is missing', function (?string $secret) {
    config(['feedback.resend.webhook_secret' => $secret]);

    mailNotice('email.received')->assertBadRequest();
})->with([null, '', 'whsec_', 'short']);

it('needs no session and no CSRF token', function () {
    mailNotice('email.received')->assertOk()->assertCookieMissing('laravel_session');

    expect(app('router')->getRoutes()->getByName('feedback.webhook')->gatherMiddleware())->toBe([]);
});

it('registers a received message once, counts it once and asks for its content', function () {
    mailNotice('email.received', id: 'msg_1')->assertOk();
    mailNotice('email.received', id: 'msg_1')->assertOk();
    // The same message in another notice.
    mailNotice('email.received', id: 'msg_2')->assertOk();

    expect(InboundMessage::query()->sole())->status->toBe(InboundStatus::Received)->provider_email_id->toBe('email-1')
        ->and(counted())->toEqualCanonicalizing(['account:10' => 1, 'inbound:10' => 1, 'account:7' => 1])
        ->and(WebhookEvent::query()->whereNotNull('processed_at')->count())->toBe(2);
    Queue::assertPushedOn('feedback', FetchInbound::class);
    // The fetch is unique for each message.
    Queue::assertPushed(FetchInbound::class, 1);
});

it('does the work again when the first notice stopped halfway', function () {
    WebhookEvent::query()->create(['provider_event_id' => 'msg_1', 'type' => 'email.received']);

    mailNotice('email.received', id: 'msg_1')->assertOk();

    expect(InboundMessage::query()->count())->toBe(1)->and(WebhookEvent::query()->sole()->processed_at)->not->toBeNull();
    Queue::assertPushed(FetchInbound::class, 1);
});

it('leaves the notice open when its work fails', function () {
    config(['feedback.reply_domain' => null]);

    mailNotice('email.received', id: 'msg_1')->assertInternalServerError();
    expect(WebhookEvent::query()->sole()->processed_at)->toBeNull();
});

it('asks again for the content after the queue was down', function () {
    $broken = Mockery::mock(Dispatcher::class);
    $broken->shouldReceive('dispatch')->once()->andThrow(new RuntimeException('queue down'));
    $working = app(Dispatcher::class);

    app()->instance(Dispatcher::class, $broken);
    mailNotice('email.received', id: 'msg_1')->assertInternalServerError();

    app()->instance(Dispatcher::class, $working);
    mailNotice('email.received', id: 'msg_1')->assertOk();

    Queue::assertPushed(FetchInbound::class, 1);
});

it('understands an address with a name', function () {
    mailNotice('email.received', ['to' => ['Equipe <R-1@Reply.Example.Test>']])->assertOk();

    expect(InboundMessage::query()->count())->toBe(1);
});

it('ignores mail for other domains of the same account', function (array $to) {
    mailNotice('email.received', ['to' => $to])->assertOk();

    expect(InboundMessage::query()->count())->toBe(0)->and(counted())->toBe([]);
    Queue::assertNothingPushed();
})->with([
    [['help@example.test']],
    [['r-1@reply.example.test.evil.test']],
    [['r-1@other-reply.example.test']],
    [[]],
]);

it('reads the envelope address when the visible one is another', function () {
    mailNotice('email.received', ['to' => ['list@example.test'], 'received_for' => ['r-1@reply.example.test']])->assertOk();

    expect(InboundMessage::query()->count())->toBe(1);
});

it('accepts and drops signed notices it does not understand', function (?string $body, string $type) {
    mailNotice($type, body: $body)->assertOk();
})->with([
    'not json' => ['hello', 'x'],
    'a list' => ['[1,2]', 'x'],
    'no message' => ['{"type":"domain.updated","data":{"id":"1"}}', 'x'],
    'types changed' => ['{"type":["email.received"],"data":"text"}', 'x'],
    'strange recipients' => ['{"type":"email.received","data":{"email_id":"email-1","to":{"a":[1]},"created_at":"never"}}', 'x'],
    'unknown type' => [null, 'email.opened'],
]);

it('records the delivery', function () {
    $message = OutboundMessage::factory()->create(['status' => OutboundStatus::Sent, 'provider_message_id' => 'email-1']);

    mailNotice('email.delivered', ['to' => ['person7@people.example.test']])->assertOk();

    expect($message->refresh())->delivered_at->not->toBeNull()->bounced_at->toBeNull()->status->toBe(OutboundStatus::Sent);
});

it('blocks an address after a permanent failure or a complaint', function (string $type, array $data, ?SuppressionReason $expected) {
    $hash = app(Fingerprint::class)->address('person7@people.example.test');
    Recipient::factory()->create(['address_hash' => $hash]);
    $message = OutboundMessage::factory()->create(['status' => OutboundStatus::Sent, 'provider_message_id' => 'email-1']);

    mailNotice($type, ['to' => ['Person7@people.example.test'], ...$data])->assertOk();

    expect(Suppression::query()->where('address_hash', $hash)->first()?->reason)->toBe($expected)
        ->and($message->refresh()->bounced_at === null)->toBe($expected !== SuppressionReason::Bounced);
})->with([
    'permanent' => ['email.bounced', ['bounce' => ['type' => 'Permanent']], SuppressionReason::Bounced],
    'temporary' => ['email.bounced', ['bounce' => ['type' => 'Temporary']], null],
    'complaint' => ['email.complained', [], SuppressionReason::Complained],
]);

it('blocks only addresses the package knows', function () {
    mailNotice('email.complained', ['to' => ['customer@app.example.test']])->assertOk();
    expect(Suppression::query()->count())->toBe(0);

    // Its own message counts even when the address of the person changed meanwhile.
    OutboundMessage::factory()->create(['status' => OutboundStatus::Sent, 'provider_message_id' => 'email-2']);
    mailNotice('email.complained', ['email_id' => 'email-2', 'to' => ['old@people.example.test']])->assertOk();
    expect(Suppression::query()->count())->toBe(1);
});
