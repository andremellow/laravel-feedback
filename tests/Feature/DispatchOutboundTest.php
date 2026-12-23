<?php

use Andremellow\Feedback\Actions\FlagUncertainDelivery;
use Andremellow\Feedback\Actions\ReviewStuckMessages;
use Andremellow\Feedback\Actions\RunFirstContact;
use Andremellow\Feedback\Contracts\MailGateway;
use Andremellow\Feedback\Data\Contact;
use Andremellow\Feedback\Data\Evaluation;
use Andremellow\Feedback\Enums\ConversationStatus;
use Andremellow\Feedback\Enums\DraftStatus;
use Andremellow\Feedback\Enums\OutboundStatus;
use Andremellow\Feedback\Enums\QuotaKind;
use Andremellow\Feedback\Enums\SuppressionReason;
use Andremellow\Feedback\Enums\TemplateVersionStatus;
use Andremellow\Feedback\Jobs\SendOutbound;
use Andremellow\Feedback\Models\Approval;
use Andremellow\Feedback\Models\InboundMessage;
use Andremellow\Feedback\Models\OutboundMessage;
use Andremellow\Feedback\Models\QuotaCounter;
use Andremellow\Feedback\Models\Suppression;
use Andremellow\Feedback\Models\TemplateVersion;
use Andremellow\Feedback\Services\QuotaService;
use Andremellow\Feedback\Services\SettingService;
use Andremellow\Feedback\Support\Fingerprint;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Workbench\App\Audience\TenGroupsAudience;

beforeEach(function () {
    Queue::fake();
    $this->travelTo('2026-12-22 15:00:00');
    turnSendingOn();
});

/** The automatic message of account 7, queued by a real run. */
function queuedMessage(): OutboundMessage
{
    publishedTemplate();
    TenGroupsAudience::add('7');
    test()->actingAs(routineToken());
    app(RunFirstContact::class)->handle();

    return OutboundMessage::query()->sole();
}

function used(QuotaKind $kind, string $period = '2026-12-22'): int
{
    return (int) QuotaCounter::query()->where('kind', $kind)->where('period', $period)->value('count');
}

it('sends the automatic message to the address of the app, once', function () {
    resendAnswers();
    $message = queuedMessage();

    expect(dispatchOutbound($message))->status->toBe(OutboundStatus::Sent)->provider_message_id->toBe('provider-1')->sent_at->not->toBeNull();
    dispatchOutbound($message);

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use ($message) {
        $data = $request->data();

        return $data['to'] === ['person7@people.example.test']
            && $data['reply_to'] === 'r-'.$message->conversation->reply_token.'@reply.example.test'
            && str_contains($data['text'], trim($data['headers']['List-Unsubscribe'], '<>'))
            && $data['headers']['List-Unsubscribe-Post'] === 'List-Unsubscribe=One-Click'
            && $request->hasHeader('Idempotency-Key', 'fb-'.$message->public_code);
    });
    expect([used(QuotaKind::Automatic), used(QuotaKind::Total), used(QuotaKind::Account), used(QuotaKind::Account, '2026-12')])->toBe([1, 1, 1, 1]);
});

it('calls the provider outside any transaction', function () {
    $level = null;
    $outside = DB::transactionLevel();
    Http::fake(function () use (&$level) {
        $level = DB::transactionLevel();

        return Http::response(['id' => 'provider-1']);
    });
    dispatchOutbound(queuedMessage());

    expect($level)->toBe($outside);
});

it('checks everything again right before sending', function (Closure $change, string $reason) {
    Http::fake();
    $message = queuedMessage();
    $change($message);

    expect(dispatchOutbound($message))->status->toBe(OutboundStatus::Canceled)->failure_code->toBe($reason)->claimed_at->toBeNull()
        ->and(used(QuotaKind::Automatic) + used(QuotaKind::Total))->toBe(0);
    Http::assertNothingSent();
})->with([
    'no longer fits' => [fn () => TenGroupsAudience::add('7', evaluation: Evaluation::notEligible('has_activity')), 'has_activity'],
    'signal lost' => [fn () => TenGroupsAudience::add('7', evaluation: Evaluation::reportOnly('signal_incomplete')), 'signal_incomplete'],
    'changed group' => [fn () => TenGroupsAudience::add('7', 'group_3'), 'outside_group'],
    'new address' => [fn () => TenGroupsAudience::add('7', contact: new Contact('new@people.example.test')), 'address_changed'],
    'unsubscribed' => [fn () => Suppression::factory()->create(['address_hash' => app(Fingerprint::class)->address('person7@people.example.test')]), 'suppressed'],
    'sending off' => [fn () => app(SettingService::class)->setSending(false), 'sending_off'],
    'after hours' => [fn () => test()->travelTo('2026-12-22 21:00:00'), 'outside_sending_hours'],
    'new version of the text' => [fn () => TemplateVersion::query()->update(['status' => TemplateVersionStatus::Retired]), 'template_changed'],
    'account gone' => [fn (OutboundMessage $message) => $message->conversation->recipient->update(['subject_id' => null]), 'account_gone'],
    'no sender' => [fn () => config(['feedback.from' => null]), 'not_configured'],
]);

it('turns each answer of the provider into the right state', function (int $status, array $body, OutboundStatus $expected, ConversationStatus $conversation) {
    resendAnswers($status, $body);

    expect(dispatchOutbound(queuedMessage()))->status->toBe($expected)->conversation->status->toBe($conversation)
        // A place in the quota is never given back.
        ->and(used(QuotaKind::Automatic))->toBe(1);
})->with([
    'refused' => [422, ['name' => 'validation_error'], OutboundStatus::Failed, ConversationStatus::NeedsAttention],
    'limited' => [429, ['name' => 'rate_limit_exceeded'], OutboundStatus::Canceled, ConversationStatus::AwaitingThem],
    'same key running' => [409, [], OutboundStatus::NeedsReview, ConversationStatus::NeedsAttention],
    'down' => [500, [], OutboundStatus::NeedsReview, ConversationStatus::NeedsAttention],
]);

it('sends an uncertain message to review and never tries it again', function () {
    $attempts = 0;
    Http::fake(function () use (&$attempts) {
        $attempts++;

        throw new ConnectionException('timeout');
    });
    $message = queuedMessage();

    expect(dispatchOutbound($message)->status)->toBe(OutboundStatus::NeedsReview);
    dispatchOutbound($message);
    $this->travel(1)->day();
    app(ReviewStuckMessages::class)->handle();
    app(RunFirstContact::class)->handle();

    expect($message->refresh()->status)->toBe(OutboundStatus::NeedsReview)->and($attempts)->toBe(1);
    Queue::assertPushed(SendOutbound::class, 1);
});

it('ignores an answer that arrives after the review', function () {
    $message = queuedMessage();
    Http::fake(function () use ($message) {
        app(FlagUncertainDelivery::class)->handle($message->id, 'stuck');

        return Http::response(['id' => 'provider-1']);
    });

    expect(dispatchOutbound($message))->status->toBe(OutboundStatus::NeedsReview)->provider_message_id->toBeNull();
});

it('sends to review when the job dies in the middle', function () {
    $message = queuedMessage();
    $this->mock(MailGateway::class)->shouldReceive('send')->once()->andThrow(new Error('out of memory'));

    expect(fn () => dispatchOutbound($message))->toThrow(Error::class)
        ->and($message->refresh()->status)->toBe(OutboundStatus::Sending);
    (new SendOutbound($message->id))->failed(null);

    expect($message->refresh())->status->toBe(OutboundStatus::NeedsReview)->failure_code->toBe('job_failed');
});

it('changes nothing when a job that never took the message fails', function () {
    $message = queuedMessage();
    (new SendOutbound($message->id))->failed(null);

    expect($message->refresh()->status)->toBe(OutboundStatus::Pending);
});

it('leaves a closed conversation closed when the answer is bad news', function () {
    $reply = approvedReply();
    $reply->update(['status' => OutboundStatus::Sending]);
    $reply->conversation->update(['status' => ConversationStatus::Closed]);

    app(FlagUncertainDelivery::class)->handle($reply->id, 'timeout');

    expect($reply->refresh()->status)->toBe(OutboundStatus::NeedsReview)
        ->and($reply->conversation->refresh()->status)->toBe(ConversationStatus::Closed);
});

it('finds messages left behind', function () {
    $message = queuedMessage();
    $message->update(['status' => OutboundStatus::Sending, 'claimed_at' => now()]);

    $this->travel(9)->minutes();
    $this->artisan('feedback:review-stuck')->assertSuccessful();
    expect($message->refresh()->status)->toBe(OutboundStatus::Sending);

    $this->travel(2)->minutes();
    $this->artisan('feedback:review-stuck')->assertSuccessful();
    expect($message->refresh())->status->toBe(OutboundStatus::NeedsReview)->failure_code->toBe('stuck');
});

it('queues a forgotten message again inside the hours and cancels it after them', function () {
    $message = queuedMessage();
    $this->travel(11)->minutes();
    app(ReviewStuckMessages::class)->handle();
    app(ReviewStuckMessages::class)->handle();
    Queue::assertPushed(SendOutbound::class, 2);
    expect($message->refresh()->status)->toBe(OutboundStatus::Pending);

    $this->travelTo('2026-12-22 21:30:00');
    app(ReviewStuckMessages::class)->handle();
    expect($message->refresh())->status->toBe(OutboundStatus::Canceled)->failure_code->toBe('outside_sending_hours');
    Queue::assertPushed(SendOutbound::class, 2);
});

it('sends an approved reply at any hour, to the current address, using the approval', function () {
    resendAnswers();
    $this->travelTo('2026-12-23 02:00:00');
    TenGroupsAudience::add('7', evaluation: Evaluation::notEligible('has_activity'), contact: new Contact('new@people.example.test'));
    $message = approvedReply();

    expect(dispatchOutbound($message))->status->toBe(OutboundStatus::Sent)
        ->draft->status->toBe(DraftStatus::Sent)
        ->conversation->status->toBe(ConversationStatus::AwaitingThem)
        ->and(Approval::query()->sole()->consumed_at)->not->toBeNull()
        ->and(used(QuotaKind::Automatic, '2026-12-23'))->toBe(0)
        ->and(used(QuotaKind::Total, '2026-12-23'))->toBe(1);
    Http::assertSent(fn (Request $request) => $request->data()['to'] === ['new@people.example.test'] && $request->data()['text'] === 'Obrigado!');
});

it('refuses a reply whose approval does not hold', function (Closure $change, string $reason) {
    Http::fake();
    $message = approvedReply();
    $change($message);

    expect(dispatchOutbound($message))->status->toBe(OutboundStatus::Canceled)->failure_code->toBe($reason)
        ->draft->status->toBe($reason === 'new_message' ? DraftStatus::Stale : DraftStatus::Proposed);
    Http::assertNothingSent();
})->with([
    'expired' => [fn () => test()->travel(11)->minutes(), 'approval_expired'],
    'already used' => [fn () => Approval::query()->update(['consumed_at' => now()]), 'approval_expired'],
    'for another text' => [fn () => Approval::query()->update(['body_hash' => hash('sha256', 'Other')]), 'approval_expired'],
    'text changed in the row' => [fn (OutboundMessage $message) => $message->update(['body' => 'Other']), 'draft_changed'],
    'text changed in the draft' => [fn (OutboundMessage $message) => $message->draft->update(['body_hash' => hash('sha256', 'Other')]), 'draft_changed'],
    'replaced by a later one' => [fn (OutboundMessage $message) => Approval::factory()->create(['draft_id' => $message->draft_id, 'body_hash' => hash('sha256', 'Other')]), 'approval_expired'],
    'person wrote again' => [fn (OutboundMessage $message) => $message->conversation->update(['last_inbound_id' => InboundMessage::factory()->create(['conversation_id' => $message->conversation_id])->id]), 'new_message'],
    'sending off' => [fn () => app(SettingService::class)->setSending(false), 'sending_off'],
    'bounced address' => [fn () => Suppression::factory()->create(['address_hash' => app(Fingerprint::class)->address('person7@people.example.test'), 'reason' => SuppressionReason::Bounced]), 'suppressed'],
]);

it('keeps the approval unused when the claim is undone', function () {
    Http::fake();
    config(['feedback.caps.total' => 0]);

    expect(dispatchOutbound(approvedReply()))->failure_code->toBe('limit_reached')
        ->and(Approval::query()->sole()->consumed_at)->toBeNull();
});

it('still answers a person who unsubscribed and then wrote', function () {
    resendAnswers();
    $message = approvedReply();
    Suppression::factory()->create(['address_hash' => app(Fingerprint::class)->address('person7@people.example.test'), 'reason' => SuppressionReason::Unsubscribed]);

    expect(dispatchOutbound($message)->status)->toBe(OutboundStatus::Sent);
});

it('stops automatic messages at each limit and undoes the whole claim', function (string $period, QuotaKind $kind, int $count, bool $reply) {
    resendAnswers();
    $message = queuedMessage();
    QuotaCounter::factory()->create(['period' => $period, 'kind' => $kind, 'count' => $count]);

    expect(dispatchOutbound($message))->failure_code->toBe('limit_reached')
        ->and(used($kind, $period))->toBe($count);
    Http::assertNothingSent();

    expect(dispatchOutbound(approvedReply('8'))->status)->toBe($reply ? OutboundStatus::Sent : OutboundStatus::Canceled);
})->with([
    'automatic of the day' => ['2026-12-22', QuotaKind::Automatic, 5, true],
    'everything of the day' => ['2026-12-22', QuotaKind::Total, 40, false],
    'account, before the reserve' => ['2026-12-22', QuotaKind::Account, 60, true],
    'account, whole plan' => ['2026-12-22', QuotaKind::Account, 100, false],
    'month, before the reserve' => ['2026-12', QuotaKind::Account, 1800, true],
    'month, whole plan' => ['2026-12', QuotaKind::Account, 3000, false],
]);

it('never goes above 25 automatic messages, whatever the configuration', function (mixed $configured, int $cap) {
    config(['feedback.caps.automatic' => $configured]);

    expect(app(QuotaService::class)->automaticCap())->toBe($cap);
})->with([[5, 5], [25, 25], [500, 25], [-3, 0], [null, 0]]);

it('works without a daily limit in the plan', function () {
    config(['feedback.quota.daily' => null]);
    QuotaCounter::factory()->create(['period' => '2026-12-22', 'kind' => QuotaKind::Account, 'count' => 900]);

    expect(app(QuotaService::class)->automaticRoom(CarbonImmutable::now()))->toBe(5);
});

it('counts the quota by the day of UTC', function () {
    resendAnswers();
    $this->travelTo('2026-12-23 00:30:00'); // 21:30 of the 22nd in São Paulo.
    dispatchOutbound(approvedReply());

    expect(used(QuotaKind::Total, '2026-12-23'))->toBe(1)->and(used(QuotaKind::Total))->toBe(0);
});

it('never sends a reply whose draft left the approved state', function (DraftStatus $status) {
    Http::fake();
    $message = approvedReply();
    $message->draft->update(['status' => $status]);

    expect(dispatchOutbound($message))->status->toBe(OutboundStatus::Canceled)->failure_code->toBe('draft_changed')
        ->draft->status->toBe($status);
    Http::assertNothingSent();
})->with([DraftStatus::Rejected, DraftStatus::Superseded, DraftStatus::Proposed, DraftStatus::Stale]);

it('writes to the person later when our own key was refused', function () {
    $answers = [Http::response(['name' => 'validation_error'], 401), Http::response(['id' => 'provider-1'])];
    Http::fake(function () use (&$answers) {
        return array_shift($answers);
    });
    $message = queuedMessage();

    expect(dispatchOutbound($message))->status->toBe(OutboundStatus::Canceled)->failure_code->toBe('access_refused')
        ->and(app(QuotaService::class)->needsAttention(CarbonImmutable::now()))->toBeTrue();

    app(RunFirstContact::class)->handle();
    expect(dispatchOutbound($message)->status)->toBe(OutboundStatus::Sent)
        ->and(app(QuotaService::class)->needsAttention(CarbonImmutable::now()))->toBeFalse();
});

it('stops queueing a reply that never gets to be sent', function () {
    $message = approvedReply();
    config(['feedback.audience_provider' => null]);
    $this->travel(11)->minutes();
    app(ReviewStuckMessages::class)->handle();

    expect($message->refresh())->status->toBe(OutboundStatus::Canceled)->failure_code->toBe('approval_expired')->draft->status->toBe(DraftStatus::Proposed);
    Queue::assertNothingPushed();
});
