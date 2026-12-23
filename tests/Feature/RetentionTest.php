<?php

use Andremellow\Feedback\Actions\RunFirstContact;
use Andremellow\Feedback\Data\Contact;
use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\ConversationStatus;
use Andremellow\Feedback\Enums\DraftStatus;
use Andremellow\Feedback\Enums\InboundStatus;
use Andremellow\Feedback\Enums\OutboundStatus;
use Andremellow\Feedback\Enums\QuotaKind;
use Andremellow\Feedback\Facades\Feedback;
use Andremellow\Feedback\Models\AuditEvent;
use Andremellow\Feedback\Models\InboundMessage;
use Andremellow\Feedback\Models\OutboundMessage;
use Andremellow\Feedback\Models\QuotaCounter;
use Andremellow\Feedback\Models\ReplyDraft;
use Andremellow\Feedback\Services\QuotaService;
use Andremellow\Feedback\Support\Fingerprint;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Workbench\App\Audience\TenGroupsAudience;

beforeEach(function () {
    Queue::fake();
    $this->travelTo('2026-12-22 15:00:00');
});

it('erases texts by age and keeps the rows', function () {
    $received = InboundMessage::factory()->create();
    $sent = OutboundMessage::factory()->create(['status' => OutboundStatus::Sent]);
    $waiting = OutboundMessage::factory()->create();
    $draft = ReplyDraft::factory()->create();

    $this->travel(29)->days();
    $this->artisan('feedback:purge')->assertSuccessful();
    expect($received->refresh())->raw_text->not->toBeNull()->status->toBe(InboundStatus::Released);

    $this->travel(2)->days();
    $this->artisan('feedback:purge');
    expect($received->refresh())->raw_text->toBeNull()->filtered_text->toBe('It was fine.')->status->toBe(InboundStatus::Released)
        ->and($sent->refresh()->body)->toBe('Hi!');

    $this->travel(150)->days();
    $this->artisan('feedback:purge');
    expect($received->refresh())->filtered_text->toBeNull()->status->toBe(InboundStatus::Purged)
        ->and($sent->refresh())->body->toBeNull()->status->toBe(OutboundStatus::Sent)
        ->and($waiting->refresh()->body)->not->toBeNull()
        ->and($draft->refresh())->body->toBeNull()->status->toBe(DraftStatus::Stale);
});

it('gives up a message whose content never came', function () {
    $message = InboundMessage::factory()->create(['status' => InboundStatus::Received, 'raw_text' => null, 'filtered_text' => null]);
    $this->travel(31)->days();
    $this->artisan('feedback:purge');

    expect($message->refresh()->status)->toBe(InboundStatus::Purged);
});

it('forgets everything an account said and was told', function () {
    $reply = approvedReply();
    $conversation = $reply->conversation;
    $sent = OutboundMessage::factory()->create(['conversation_id' => $conversation->id, 'status' => OutboundStatus::Sent, 'dedupe_key' => 'auto:7', 'address_guard' => 'auto:'.$conversation->recipient->address_hash]);
    $other = InboundMessage::factory()->create();

    Feedback::forget(7);
    Feedback::forget(7);
    Feedback::forget('unknown');

    expect($conversation->recipient->refresh()->subject_id)->toBeNull()
        ->and($conversation->refresh()->status)->toBe(ConversationStatus::Closed)
        ->and(InboundMessage::query()->where('conversation_id', $conversation->id)->sole())->raw_text->toBeNull()->filtered_text->toBeNull()->from_hash->toBeNull()->status->toBe(InboundStatus::Purged)
        ->and($reply->refresh())->body->toBeNull()->status->toBe(OutboundStatus::Canceled)->failure_code->toBe('account_gone')
        ->and($reply->draft->refresh())->body->toBeNull()->status->toBe(DraftStatus::Stale)
        ->and($sent->refresh())->body->toBeNull()->status->toBe(OutboundStatus::Sent)->dedupe_key->toBe('forgotten:'.$sent->public_code)->address_guard->not->toBeNull()
        ->and($other->refresh()->raw_text)->not->toBeNull()
        ->and(AuditEvent::query()->where('action', AuditAction::SubjectForgotten)->sole()->subject_code)->toBe($conversation->recipient->public_code);
});

it('also forgets messages of the person that found no conversation', function () {
    $conversation = openConversation();
    $hash = fn (string $address): string => app(Fingerprint::class)->address($address);
    InboundMessage::factory()->create(['conversation_id' => $conversation->id, 'from_hash' => $hash('new@example.test')]);
    InboundMessage::factory()->create(['conversation_id' => $conversation->id, 'from_hash' => $hash('friend@example.test'), 'status' => InboundStatus::Held]);
    $lost = fn (string $address): InboundMessage => InboundMessage::factory()->create(['conversation_id' => null, 'from_hash' => $hash($address), 'status' => InboundStatus::Unmatched]);
    [$old, $new, $friend] = [$lost('person7@people.example.test'), $lost('new@example.test'), $lost('friend@example.test')];

    Feedback::forget('7');

    expect($old->refresh())->raw_text->toBeNull()->filtered_text->toBeNull()->from_hash->toBeNull()->status->toBe(InboundStatus::Purged)
        ->and($new->refresh()->raw_text)->toBeNull()
        ->and($friend->refresh()->raw_text)->not->toBeNull();
});

it('never writes to a new account with the address of a forgotten one', function () {
    turnSendingOn();
    publishedTemplate();
    resendAnswers();
    $this->actingAs(routineToken());
    TenGroupsAudience::add('7');
    app(RunFirstContact::class)->handle();
    dispatchOutbound(OutboundMessage::query()->sole());

    Feedback::forget('7');
    TenGroupsAudience::reset();
    TenGroupsAudience::add('8', contact: new Contact('person7@people.example.test'));

    expect(app(RunFirstContact::class)->handle())->count->toBe(0)->skipped->toBe(['already_contacted' => 1])
        ->and(OutboundMessage::query()->count())->toBe(1);
});

it('undoes the forgetting together with the transaction of the app', function () {
    $conversation = openConversation();

    try {
        DB::transaction(function (): void {
            Feedback::forget('7');

            throw new RuntimeException('the app gave up');
        });
    } catch (RuntimeException) {
    }

    expect($conversation->recipient->refresh()->subject_id)->toBe('7');
});

it('sends nothing to an account forgotten while its message waited', function () {
    turnSendingOn();
    Http::fake();
    $message = approvedReply();
    Feedback::forget('7');

    expect(dispatchOutbound($message)->status)->toBe(OutboundStatus::Canceled);
    Http::assertNothingSent();
});

it('warns when the reminders of the app may be at risk', function (string $period, QuotaKind $kind, int $count, bool $expected) {
    QuotaCounter::factory()->create(['period' => $period, 'kind' => $kind, 'count' => $count]);

    expect(app(QuotaService::class)->needsAttention(CarbonImmutable::now()))->toBe($expected);
})->with([
    ['2026-12-22', QuotaKind::Inbound, 19, false],
    ['2026-12-22', QuotaKind::Inbound, 20, true],
    ['2026-12-22', QuotaKind::Account, 60, false],
    ['2026-12-22', QuotaKind::Account, 61, true],
    ['2026-12', QuotaKind::Account, 1800, false],
    ['2026-12', QuotaKind::Account, 1801, true],
    ['2026-12-21', QuotaKind::Inbound, 500, false],
]);

it('warns while the provider says the quota is over', function (string $code, int $days, bool $expected) {
    OutboundMessage::factory()->create(['status' => OutboundStatus::Canceled, 'failure_code' => $code]);
    $this->travel($days)->days();

    expect(app(QuotaService::class)->needsAttention(CarbonImmutable::now()))->toBe($expected);
})->with([
    ['daily_quota_exceeded', 0, true],
    ['daily_quota_exceeded', 1, false],
    ['monthly_quota_exceeded', 5, true],
    ['monthly_quota_exceeded', 12, false],
    ['rate_limit_exceeded', 0, false],
]);
