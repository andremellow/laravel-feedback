<?php

use Andremellow\Feedback\Enums\InboundStatus;
use Andremellow\Feedback\Enums\QuotaKind;
use Andremellow\Feedback\Jobs\FetchInbound;
use Andremellow\Feedback\Models\InboundMessage;
use Andremellow\Feedback\Models\QuotaCounter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    $this->travelTo('2026-12-22 15:00:00');
});

function listed(string $id, string $to = 'r-1@reply.example.test', string $at = '2026-12-21T10:00:00Z'): array
{
    return ['id' => $id, 'to' => [$to], 'created_at' => $at];
}

it('finds the messages whose notice was lost, over every page', function () {
    InboundMessage::factory()->create(['provider_email_id' => 'known']);
    Http::fake(fn (Request $request) => Http::response(isset($request->data()['after'])
        ? ['data' => [listed('new-2')], 'has_more' => false]
        : ['data' => [listed('known'), listed('elsewhere', 'help@example.test'), listed('new-1')], 'has_more' => true]));

    $this->artisan('feedback:reconcile-inbound')->assertSuccessful();
    $this->artisan('feedback:reconcile-inbound')->assertSuccessful();

    expect(InboundMessage::query()->where('status', InboundStatus::Received)->orderBy('id')->pluck('provider_email_id')->all())->toBe(['new-1', 'new-2'])
        // In the day it arrived, once.
        ->and(QuotaCounter::query()->where('kind', QuotaKind::Inbound)->sole())->period->toBe('2026-12-21')->count->toBe(2);
    Queue::assertPushed(FetchInbound::class, 2);
    Http::assertSent(fn (Request $request) => ! isset($request->data()['after']) || $request->data()['after'] === 'new-1');
});

it('looks as far back as asked', function (array $options, string $from) {
    Http::fake(['*' => Http::response(['data' => [], 'has_more' => false])]);
    $this->artisan('feedback:reconcile-inbound', $options)->assertSuccessful();

    Http::assertSent(fn (Request $request) => $request->data()['start_date'] === $from);
})->with([[[], '2026-12-19T15:00:00Z'], [['--days' => 30], '2026-11-22T15:00:00Z']]);

it('refuses a strange number of days', function (string $days) {
    Http::fake();
    $this->artisan('feedback:reconcile-inbound', ['--days' => $days])->assertExitCode(2);
    Http::assertNothingSent();
})->with(['0', '31', '-1', 'abc']);

it('asks again for content that never came', function () {
    Http::fake(['*' => Http::response(['data' => [], 'has_more' => false])]);
    $message = InboundMessage::factory()->create(['status' => InboundStatus::Received]);

    $this->artisan('feedback:reconcile-inbound');
    Queue::assertNothingPushed();

    $this->travel(11)->minutes();
    $this->artisan('feedback:reconcile-inbound');
    Queue::assertPushed(FetchInbound::class, fn (FetchInbound $job) => $job->inboundId === $message->id);
});

it('does nothing before the receiving is configured', function (string $key) {
    Http::fake();
    config([$key => null]);

    $this->artisan('feedback:reconcile-inbound')->assertSuccessful();
    Http::assertNothingSent();
})->with(['feedback.reply_domain', 'feedback.resend.read_key', 'feedback.hash_key']);

it('fails out loud when the provider refuses', function () {
    Http::fake(['*' => Http::response(['name' => 'restricted_api_key', 'message' => 'secret detail'], 401)]);

    $this->artisan('feedback:reconcile-inbound')->expectsOutputToContain('restricted_api_key')->doesntExpectOutputToContain('secret detail')->assertFailed();
});
