<?php

use Andremellow\Feedback\Actions\DispatchOutbound;
use Andremellow\Feedback\Actions\IngestInbound;
use Andremellow\Feedback\Actions\ReceiveMailNotice;
use Andremellow\Feedback\Data\MailNotice;
use Andremellow\Feedback\Enums\InboundStatus;
use Andremellow\Feedback\Enums\OutboundStatus;
use Andremellow\Feedback\Enums\QuotaKind;
use Andremellow\Feedback\Facades\Feedback;
use Andremellow\Feedback\Models\InboundMessage;
use Andremellow\Feedback\Models\OutboundMessage;
use Andremellow\Feedback\Models\QuotaCounter;
use Andremellow\Feedback\Models\WebhookEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    $this->travelTo('2026-12-22 15:00:00');
    turnSendingOn();
});

it('registers and counts one message when its notices arrive together', function () {
    $this->race(6, fn (int $worker) => app(ReceiveMailNotice::class)->handle('msg_'.($worker % 2), new MailNotice('email.received', 'email-1', ['r-1@reply.example.test'], CarbonImmutable::now())));

    expect(InboundMessage::query()->count())->toBe(1)
        ->and(WebhookEvent::query()->whereNotNull('processed_at')->count())->toBe(2)
        ->and(QuotaCounter::query()->where('kind', QuotaKind::Inbound)->sole()->count)->toBe(1);
});

it('never answers with an old text while a new message arrives', function () {
    $reply = approvedReply();
    Http::fake(fn ($request) => $request->method() === 'POST' ? Http::response(['id' => 'provider-1']) : Http::response(receivedMail($reply->conversation)));
    $inbound = InboundMessage::factory()->create(['provider_email_id' => 'email-1', 'conversation_id' => null, 'status' => InboundStatus::Received]);

    $this->race(4, fn (int $worker) => $worker % 2 === 0 ? app(IngestInbound::class)->handle($inbound->id) : app(DispatchOutbound::class)->handle($reply->id));

    // Either order is right, but the state always tells which one happened.
    expect($inbound->refresh()->status)->toBe(InboundStatus::Released)
        ->and($reply->conversation->refresh()->last_inbound_id)->toBe($inbound->id)
        ->and($reply->refresh()->status)->toBeIn([OutboundStatus::Sent, OutboundStatus::Canceled])
        ->and($reply->failure_code)->toBe($reply->status === OutboundStatus::Sent ? null : 'new_message');
});

it('forgets an account while its messages come and go, without a deadlock', function () {
    $reply = approvedReply();
    Http::fake(fn ($request) => $request->method() === 'POST' ? Http::response(['id' => 'provider-1']) : Http::response(receivedMail($reply->conversation)));
    $inbound = InboundMessage::factory()->create(['provider_email_id' => 'email-1', 'conversation_id' => null, 'status' => InboundStatus::Received, 'raw_text' => null, 'filtered_text' => null]);

    $this->race(6, fn (int $worker) => match ($worker % 3) {
        0 => Feedback::forget('7'),
        1 => app(IngestInbound::class)->handle($inbound->id),
        2 => app(DispatchOutbound::class)->handle($reply->id),
    });

    expect(InboundMessage::query()->whereNotNull('raw_text')->count())->toBe(0)
        ->and(InboundMessage::query()->whereNotNull('filtered_text')->count())->toBe(0)
        ->and(OutboundMessage::query()->whereNotNull('body')->count())->toBe(0);
});
