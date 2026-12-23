<?php

use Andremellow\Feedback\Enums\QuotaKind;
use Andremellow\Feedback\Jobs\SendOutbound;
use Andremellow\Feedback\Models\QuotaCounter;
use Andremellow\Feedback\Support\FeedbackQueue;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

/** @return list<string> */
function scheduledCommands(): array
{
    app()->forgetInstance(Schedule::class);

    return collect(app(Schedule::class)->events())
        ->filter(fn ($event) => $event->onOneServer)
        ->map(fn ($event) => preg_replace('/.*(feedback:[a-z-]+).*/', '$1', $event->command))
        ->values()->all();
}

function mailFromTheApp(string $mailer): int
{
    Mail::mailer($mailer)->raw('Hello', fn ($message) => $message->to(['a@people.example.test', 'b@people.example.test'])->bcc('c@people.example.test')->subject('Hi'));

    return (int) QuotaCounter::query()->where('kind', QuotaKind::Account)->where('period', now()->utc()->format('Y-m-d'))->value('count');
}

it('schedules its own commands on one server, unless told not to', function () {
    expect(scheduledCommands())->toEqualCanonicalizing(['feedback:review-stuck', 'feedback:reconcile-inbound', 'feedback:purge']);

    config(['feedback.schedule.enabled' => false]);
    expect(scheduledCommands())->toBe([]);
});

it('counts mail the app sends through Resend, one for each address', function (array $mailer, ?array $chosen, int $expected) {
    // The log transport stands in for the real one; only the configured name matters to the counter.
    Mail::extend('resend', fn () => new ArrayTransport);
    config(['mail.mailers.under_test' => $mailer, 'feedback.quota.mailers' => $chosen]);

    expect(mailFromTheApp('under_test'))->toBe($expected)
        ->and((int) QuotaCounter::query()->where('period', now()->utc()->format('Y-m'))->value('count'))->toBe($expected);
})->with([
    'resend' => [['transport' => 'resend'], null, 3],
    'another provider' => [['transport' => 'array'], null, 0],
    'chosen by name' => [['transport' => 'array'], ['under_test'], 3],
    'not chosen' => [['transport' => 'resend'], ['other'], 0],
    'resend behind another' => [['transport' => 'roundrobin', 'mailers' => ['array_mailer', 'resend_mailer']], null, 3],
])->defer(fn () => config([
    'mail.mailers.array_mailer' => ['transport' => 'array'],
    'mail.mailers.resend_mailer' => ['transport' => 'resend'],
]));

it('stops counting when told to', function () {
    config(['feedback.quota.count_app_mail' => false, 'feedback.quota.mailers' => ['array']]);

    expect(mailFromTheApp('array'))->toBe(0);
});

it('never breaks the mail of the app when counting fails', function () {
    config(['feedback.quota.mailers' => ['array']]);
    Schema::drop('feedback_quota_counters');

    Mail::mailer('array')->raw('Hello', fn ($message) => $message->to('a@people.example.test')->subject('Hi'));

    expect(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(1);
});

it('uses the queue the app chose', function (?string $name) {
    Queue::fake();
    config(['feedback.queue.name' => $name]);
    app(FeedbackQueue::class)->push(new SendOutbound(1));

    Queue::assertPushed(SendOutbound::class, fn (SendOutbound $job) => $job->queue === $name && $job->afterCommit && $job->tries === 1 && $job->timeout === 60);
})->with(['feedback', null]);
