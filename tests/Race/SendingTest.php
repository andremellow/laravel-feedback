<?php

use Andremellow\Feedback\Actions\ApproveReply;
use Andremellow\Feedback\Actions\DispatchOutbound;
use Andremellow\Feedback\Actions\ForgetSubject;
use Andremellow\Feedback\Actions\ProposeReply;
use Andremellow\Feedback\Actions\RunFirstContact;
use Andremellow\Feedback\Data\Contact;
use Andremellow\Feedback\Enums\ConversationStatus;
use Andremellow\Feedback\Enums\DraftStatus;
use Andremellow\Feedback\Enums\OutboundStatus;
use Andremellow\Feedback\Enums\QuotaKind;
use Andremellow\Feedback\Exceptions\ProposalRefused;
use Andremellow\Feedback\Jobs\SendOutbound;
use Andremellow\Feedback\Models\Approval;
use Andremellow\Feedback\Models\Conversation;
use Andremellow\Feedback\Models\OutboundMessage;
use Andremellow\Feedback\Models\QuotaCounter;
use Andremellow\Feedback\Models\ReplyDraft;
use Andremellow\Feedback\Services\QuotaService;
use Andremellow\Feedback\Services\ReplyDraftService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Workbench\App\Audience\TenGroupsAudience;

beforeEach(function () {
    Queue::fake();
    $this->travelTo('2026-12-22 15:00:00');
    turnSendingOn();
});

/** Sends one message in this process and answers how many calls reached the provider. */
function callsWhenSending(int $id): int
{
    app(DispatchOutbound::class)->handle($id);

    return Http::recorded()->count();
}

it('sends one message once when several workers take it', function () {
    resendAnswers();
    publishedTemplate();
    TenGroupsAudience::add('7');
    $this->actingAs(routineToken());
    app(RunFirstContact::class)->handle();
    $id = OutboundMessage::query()->sole()->id;

    expect(array_sum($this->race(6, fn () => callsWhenSending($id))))->toBe(1)
        ->and(OutboundMessage::query()->sole()->status)->toBe(OutboundStatus::Sent)
        ->and(QuotaCounter::query()->where('kind', QuotaKind::Total)->sole()->count)->toBe(1);
});

it('gives the last place of the day to one message only', function () {
    resendAnswers();
    QuotaCounter::factory()->create(['period' => '2026-12-22', 'kind' => QuotaKind::Total, 'count' => 39]);
    $ids = array_map(fn (int $subject) => approvedReply((string) $subject)->id, range(1, 6));

    expect(array_sum($this->race(6, fn (int $worker) => callsWhenSending($ids[$worker]))))->toBe(1)
        ->and(QuotaCounter::query()->where('kind', QuotaKind::Total)->sole()->count)->toBe(40)
        ->and(OutboundMessage::query()->where('failure_code', 'limit_reached')->count())->toBe(5)
        ->and(Approval::query()->whereNotNull('consumed_at')->count())->toBe(1);
});

it('counts every message when the counter of the day does not exist yet', function () {
    $this->race(6, fn () => DB::transaction(fn () => app(QuotaService::class)->record(1, CarbonImmutable::now()), attempts: 3));

    expect(QuotaCounter::query()->where('kind', QuotaKind::Account)->pluck('count')->all())->toBe([6, 6]);
});

it('uses one approval once', function () {
    $message = approvedReply();

    expect(array_filter($this->race(6, fn () => app(ReplyDraftService::class)->consumeApproval($message->draft_id, $message->body_hash, CarbonImmutable::now()))))->toHaveCount(1);
});

it('queues each person once when the routine runs several times at once', function () {
    publishedTemplate();
    foreach (range(1, 3) as $id) {
        TenGroupsAudience::add((string) $id);
    }
    TenGroupsAudience::add('4', contact: new Contact('person1@people.example.test'));
    $this->actingAs(routineToken());

    $answers = $this->race(4, fn () => [app(RunFirstContact::class)->handle()->count, Queue::pushed(SendOutbound::class)->count()]);

    expect(array_sum(array_column($answers, 0)))->toBe(3)
        ->and(array_sum(array_column($answers, 1)))->toBe(3)
        ->and(OutboundMessage::query()->count())->toBe(3)
        ->and(Conversation::query()->count())->toBe(3);
});

it('writes once when accounts with one address are queued at the same moment', function () {
    publishedTemplate();
    $this->actingAs(routineToken());

    $counts = $this->race(5, function (int $worker) {
        TenGroupsAudience::add((string) ($worker + 1), contact: new Contact('same@people.example.test'));

        return app(RunFirstContact::class)->handle()->count;
    });

    expect(array_sum($counts))->toBe(1)
        ->and(OutboundMessage::query()->count())->toBe(1)
        ->and(Conversation::query()->count())->toBe(1);
});

it('forgets accounts while their replies are being sent, without a deadlock', function () {
    resendAnswers();
    $replies = array_map(fn (int $subject) => approvedReply((string) $subject), range(1, 8));

    $this->race(4, function (int $worker) use ($replies): bool {
        foreach ($replies as $index => $reply) {
            $worker % 2 === 0 ? app(DispatchOutbound::class)->handle($reply->id) : app(ForgetSubject::class)->handle((string) ($index + 1));
        }

        return true;
    });

    expect(OutboundMessage::query()->whereNotNull('body')->count())->toBe(0)
        ->and(OutboundMessage::query()->whereNotIn('status', [OutboundStatus::Sent, OutboundStatus::Canceled])->count())->toBe(0)
        ->and(Conversation::query()->where('status', '!=', ConversationStatus::Closed)->count())->toBe(0);
});

it('approves one text once when several clicks arrive together', function () {
    $draft = proposal(answeredConversation());
    $this->actingAs(administrator());

    $answers = $this->race(6, function () use ($draft): int {
        try {
            app(ApproveReply::class)->handle($draft->public_code, $draft->body_hash);
        } catch (ValidationException) {
            return 0;
        }

        return Queue::pushed(SendOutbound::class)->count();
    });

    expect(array_sum($answers))->toBe(1)
        ->and(Approval::query()->count())->toBe(1)
        ->and(OutboundMessage::query()->where('dedupe_key', 'reply:'.$draft->id)->count())->toBe(1);
});

it('keeps the limit of proposals when several arrive together', function () {
    $conversation = answeredConversation();
    $this->actingAs(supportToken());

    $answers = $this->race(6, function (int $worker) use ($conversation): int {
        try {
            app(ProposeReply::class)->handle($conversation->public_code, "Texto {$worker}");
        } catch (ProposalRefused) {
            return 0;
        }

        return 1;
    });

    expect(array_sum($answers))->toBe(3)
        ->and(ReplyDraft::query()->count())->toBe(3)
        ->and(ReplyDraft::query()->where('status', DraftStatus::Proposed)->count())->toBe(1);
});
