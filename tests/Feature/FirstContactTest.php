<?php

use Andremellow\Feedback\Actions\RunFirstContact;
use Andremellow\Feedback\Actions\SetSending;
use Andremellow\Feedback\Data\Contact;
use Andremellow\Feedback\Data\Evaluation;
use Andremellow\Feedback\Data\FirstContactResult;
use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\OutboundStatus;
use Andremellow\Feedback\Enums\QuotaKind;
use Andremellow\Feedback\Enums\SuppressionReason;
use Andremellow\Feedback\Jobs\SendOutbound;
use Andremellow\Feedback\Models\AuditEvent;
use Andremellow\Feedback\Models\Conversation;
use Andremellow\Feedback\Models\OutboundMessage;
use Andremellow\Feedback\Models\QuotaCounter;
use Andremellow\Feedback\Models\Recipient;
use Andremellow\Feedback\Models\Suppression;
use Andremellow\Feedback\Support\Fingerprint;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Workbench\App\Audience\TenGroupsAudience;
use Workbench\App\Models\User;

beforeEach(function () {
    Queue::fake();
    $this->travelTo('2026-12-22 15:00:00'); // Noon in São Paulo.
    $this->actingAs(routineToken());
});

function runFirstContact(?string $segment = null): FirstContactResult
{
    return app(RunFirstContact::class)->handle($segment);
}

/** @return list<string> Accounts written to, in order. */
function queuedAccounts(): array
{
    return OutboundMessage::query()->orderBy('id')->pluck('dedupe_key')->map(fn (string $key) => substr($key, 5))->all();
}

it('only counts while sending is off', function () {
    publishedTemplate();
    foreach (range(1, 8) as $id) {
        TenGroupsAudience::add((string) $id);
    }

    expect(runFirstContact())->simulation->toBeTrue()->count->toBe(8)->stoppedBy->toBeNull()
        ->and(OutboundMessage::query()->count() + Recipient::query()->count() + Conversation::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('queues the groups in order, newest account first, up to the daily limit', function () {
    turnSendingOn();
    publishedTemplate();
    foreach ([['20', 'group_2'], ['19', 'group_2'], ['3', 'group_1'], ['2', 'group_1'], ['1', 'group_1'], ['18', 'group_2'], ['17', 'group_2']] as [$id, $group]) {
        TenGroupsAudience::add($id, $group);
    }

    expect(runFirstContact())->simulation->toBeFalse()->count->toBe(5)->stoppedBy->toBe('daily_limit')
        ->and(queuedAccounts())->toBe(['3', '2', '1', '20', '19']);

    Queue::assertPushedOn('feedback', SendOutbound::class);
    Queue::assertPushed(SendOutbound::class, 5);

    // What waits already holds its place.
    expect(runFirstContact())->count->toBe(0)->stoppedBy->toBe('daily_limit');
});

it('leaves room for the mail of the app', function () {
    turnSendingOn();
    publishedTemplate();
    foreach (range(1, 5) as $id) {
        TenGroupsAudience::add((string) $id);
    }
    QuotaCounter::factory()->create(['period' => '2026-12-22', 'kind' => QuotaKind::Account, 'count' => 58]);

    expect(runFirstContact()->count)->toBe(2);
});

it('writes one message ever, whatever the group or the version', function () {
    turnSendingOn();
    publishedTemplate();
    publishedTemplate('template_3');
    TenGroupsAudience::add('7', 'group_1');
    runFirstContact();
    OutboundMessage::query()->sole()->update(['status' => OutboundStatus::Sent]);

    TenGroupsAudience::add('7', 'group_3');

    expect(runFirstContact())->count->toBe(0)->skipped->toBe(['already_contacted' => 1])
        ->and(OutboundMessage::query()->count())->toBe(1);
});

it('does not write to the same address again when the account is new', function (OutboundStatus $status) {
    turnSendingOn();
    publishedTemplate();
    TenGroupsAudience::add('7', contact: new Contact('Same@people.example.test'));
    runFirstContact();
    OutboundMessage::query()->sole()->update(['status' => $status, 'dedupe_key' => 'forgotten:x']);

    TenGroupsAudience::reset();
    TenGroupsAudience::add('8', contact: new Contact('same@people.example.test'));

    expect(runFirstContact())->count->toBe(0)->skipped->toBe(['already_contacted' => 1]);
})->with([OutboundStatus::Sent, OutboundStatus::Failed, OutboundStatus::NeedsReview]);

it('writes once to two accounts with one address in the same run', function (bool $live) {
    $live && turnSendingOn();
    publishedTemplate();
    TenGroupsAudience::add('8', contact: new Contact('same@people.example.test'));
    TenGroupsAudience::add('7', contact: new Contact('same@people.example.test'));

    expect(runFirstContact())->count->toBe(1)->skipped->toBe(['already_contacted' => 1])
        ->and(Conversation::query()->count())->toBe($live ? 1 : 0);
})->with([true, false]);

it('gives a canceled message another chance and no other', function (OutboundStatus $status, int $count) {
    turnSendingOn();
    publishedTemplate();
    TenGroupsAudience::add('7', evaluation: Evaluation::eligible(['setup_completed' => true]));
    runFirstContact();
    OutboundMessage::query()->sole()->update(['status' => $status, 'failure_code' => 'limit_reached']);

    expect(runFirstContact()->count)->toBe($count)
        ->and(OutboundMessage::query()->sole()->status)->toBe($count === 1 ? OutboundStatus::Pending : $status)
        ->and(Conversation::query()->sole()->report_attributes)->toBe(['setup_completed' => true]);
})->with([[OutboundStatus::Canceled, 1], [OutboundStatus::Pending, 0], [OutboundStatus::Sending, 0], [OutboundStatus::Sent, 0], [OutboundStatus::Failed, 0], [OutboundStatus::NeedsReview, 0]]);

it('respects the hours of São Paulo', function (string $utc, bool $open) {
    turnSendingOn();
    publishedTemplate();
    TenGroupsAudience::add('7');
    $this->travelTo($utc);

    expect(runFirstContact())->count->toBe($open ? 1 : 0)->stoppedBy->toBe($open ? null : 'outside_sending_hours');
})->with([['2026-12-22 11:59:59', false], ['2026-12-22 12:00:00', true], ['2026-12-22 20:59:59', true], ['2026-12-22 21:00:00', false]]);

it('says why people and groups were left out', function () {
    publishedTemplate();
    TenGroupsAudience::add('1', evaluation: Evaluation::reportOnly('signal_incomplete'));
    TenGroupsAudience::add('2', evaluation: Evaluation::notEligible('invited_account'));
    TenGroupsAudience::add('3', contact: new Contact('not an address'));
    TenGroupsAudience::add('4');
    TenGroupsAudience::add('5');
    TenGroupsAudience::add('6', 'group_3');
    TenGroupsAudience::add('7', 'group_10');
    Suppression::factory()->create(['address_hash' => app(Fingerprint::class)->address('person4@people.example.test'), 'reason' => SuppressionReason::Unsubscribed]);

    $result = runFirstContact();

    expect($result)->count->toBe(1)
        ->skipped->toEqualCanonicalizing(['signal_incomplete' => 1, 'invited_account' => 1, 'no_contact' => 1, 'suppressed' => 1])
        ->withoutTemplate->toBe(['group_3', 'group_4', 'group_5', 'group_6', 'group_7', 'group_8', 'group_9'])
        ->and(json_encode($result))->not->toContain('people.example.test')->not->toContain('Planted');
});

it('uses the language of each person', function () {
    turnSendingOn();
    publishedTemplate('welcome', 'pt', 'Como foi?');
    publishedTemplate('welcome', 'en', 'How was it?');
    TenGroupsAudience::add('1', contact: new Contact('one@people.example.test', 'en-US'));
    TenGroupsAudience::add('2', contact: new Contact('two@people.example.test'));
    runFirstContact();

    expect(OutboundMessage::query()->orderBy('id')->pluck('subject')->all())->toBe(['How was it?', 'Como foi?'])
        ->and(OutboundMessage::query()->first()->body)->toContain('/feedback/unsubscribe/')->not->toContain('{unsubscribe_url}');
});

it('runs one group when asked and refuses unknown ones', function () {
    publishedTemplate();
    TenGroupsAudience::add('1', 'group_1');
    TenGroupsAudience::add('2', 'group_2');

    expect(runFirstContact('group_2')->count)->toBe(1)
        ->and(AuditEvent::query()->where('action', AuditAction::FirstContactRun)->sole())->subject_code->toBe('group_2')->meta->toBe(['mode' => 'simulation', 'count' => 1, 'stopped_by' => null])
        ->and(fn () => runFirstContact('person1@people.example.test'))->toThrow(ValidationException::class);
});

it('is only for the routine token', function (Closure $actor) {
    $this->actingAs($actor());
    runFirstContact();
})->with(['administrator' => administrator(...), 'support token' => supportToken(...), 'ordinary person' => fn () => User::factory()->create()])->throws(AuthorizationException::class);

it('turns sending on and off, only by an administrator and only when it is configured', function () {
    expect(fn () => app(SetSending::class)->handle(true))->toThrow(AuthorizationException::class);
    $this->actingAs(administrator());

    config(['feedback.unsubscribe_key' => 'short']);
    expect(fn () => app(SetSending::class)->handle(true))->toThrow(ValidationException::class, 'unsubscribe_key');

    config(['feedback.unsubscribe_key' => str_repeat('u', 32)]);
    app(SetSending::class)->handle(true);
    publishedTemplate();
    TenGroupsAudience::add('7');
    $this->actingAs(routineToken());
    expect(runFirstContact()->simulation)->toBeFalse();

    $this->actingAs(administrator());
    app(SetSending::class)->handle(false);
    $this->actingAs(routineToken());
    expect(runFirstContact()->simulation)->toBeTrue()
        ->and(AuditEvent::query()->whereIn('action', [AuditAction::SendingEnabled, AuditAction::SendingDisabled])->count())->toBe(2);
});
