<?php

use Andremellow\Feedback\Actions\CloseConversation;
use Andremellow\Feedback\Actions\DiscardInbound;
use Andremellow\Feedback\Actions\EditDraft;
use Andremellow\Feedback\Actions\RefetchInbound;
use Andremellow\Feedback\Actions\RegisterStop;
use Andremellow\Feedback\Actions\RejectDraft;
use Andremellow\Feedback\Actions\ReleaseInbound;
use Andremellow\Feedback\Actions\ResolveDelivery;
use Andremellow\Feedback\Enums\ActorType;
use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\ConversationStatus;
use Andremellow\Feedback\Enums\DraftStatus;
use Andremellow\Feedback\Enums\HoldReason;
use Andremellow\Feedback\Enums\InboundStatus;
use Andremellow\Feedback\Enums\OutboundStatus;
use Andremellow\Feedback\Enums\SuppressionReason;
use Andremellow\Feedback\Enums\TokenScope;
use Andremellow\Feedback\Jobs\FetchInbound;
use Andremellow\Feedback\Livewire\ConversationPage;
use Andremellow\Feedback\Models\AuditEvent;
use Andremellow\Feedback\Models\Conversation;
use Andremellow\Feedback\Models\InboundMessage;
use Andremellow\Feedback\Models\OutboundMessage;
use Andremellow\Feedback\Models\ReplyDraft;
use Andremellow\Feedback\Models\Suppression;
use Andremellow\Feedback\Support\Fingerprint;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Workbench\App\Models\User;

beforeEach(function () {
    Queue::fake();
    $this->travelTo('2026-12-22 15:00:00');
    turnSendingOn();
});

/** The fields an Action refused, with their words. */
function problems(Closure $attempt): array
{
    try {
        $attempt();
    } catch (ValidationException $exception) {
        return array_map(fn (array $words): string => $words[0], $exception->errors());
    }

    return [];
}

function heldMessage(Conversation $conversation, array $values = []): InboundMessage
{
    $message = InboundMessage::factory()->create(['conversation_id' => $conversation->id, 'status' => InboundStatus::Held, 'hold_reason' => HoldReason::SenderMismatch, 'raw_text' => 'Outro endereço.', 'filtered_text' => 'Outro endereço.', ...$values]);
    $conversation->update(['last_inbound_id' => $message->id, 'status' => ConversationStatus::NeedsAttention]);

    return $message;
}

/** The person writes again through the real path of a received message. */
function writesAgain(Conversation $conversation): void
{
    expect(ingest(waitingInbound($conversation))->status)->toBe(InboundStatus::Released);
}

// A reply that was refused or is uncertain, and a person who writes again.

it('lets the assistant propose again when an approved reply did not end well', function (int $status, OutboundStatus $ended) {
    resendAnswers($status, []);
    $message = dispatchOutbound(approvedReply());
    $conversation = $message->conversation;
    expect($message->status)->toBe($ended)
        ->and($message->draft->status)->toBe(DraftStatus::Approved)
        ->and($conversation->refresh()->status)->toBe(ConversationStatus::NeedsAttention);

    writesAgain($conversation);

    $token = bearer(TokenScope::Support);
    expect($message->draft->refresh()->status)->toBe(DraftStatus::Stale)
        ->and(toolAnswer($token, 'list_conversations')['conversations'][0]['draft'])->toBeNull()
        ->and(toolAnswer($token, 'get_conversation', ['conversation_code' => $conversation->public_code])['draft'])->toBeNull()
        ->and(toolAnswer($token, 'propose_reply', ['conversation_code' => $conversation->public_code, 'body' => 'Obrigado de novo!']))->toBeArray()
        ->and(ReplyDraft::query()->proposed()->sole()->body)->toBe('Obrigado de novo!');
})->with(['refused' => [400, OutboundStatus::Failed], 'uncertain' => [500, OutboundStatus::NeedsReview]]);

it('retires the text when the person writes while the provider still answers', function (int $status, ConversationStatus $left) {
    $message = approvedReply();
    Http::fake(['api.resend.com/emails' => function () use ($message, $status) {
        personWrites($message->conversation);

        return Http::response(['id' => 'provider-1'], $status);
    }]);

    dispatchOutbound($message);

    expect($message->draft->refresh()->status)->toBe(DraftStatus::Stale)
        ->and($message->conversation->refresh()->status)->toBe($left);
})->with(['refused' => [400, ConversationStatus::AwaitingUs], 'uncertain' => [500, ConversationStatus::NeedsAttention]]);

it('writes down that an uncertain reply left even after the person wrote again', function () {
    resendAnswers(500, []);
    $message = dispatchOutbound(approvedReply());
    writesAgain($message->conversation);

    $this->actingAs(administrator());
    app(ResolveDelivery::class)->handle($message->public_code, true);

    expect($message->refresh()->status)->toBe(OutboundStatus::Sent)
        ->and($message->draft->refresh()->status)->toBe(DraftStatus::Sent)
        ->and($message->conversation->refresh()->status)->toBe(ConversationStatus::AwaitingUs);
});

it('does not offer an old text again when the person already wrote something newer', function () {
    resendAnswers(500, []);
    $message = dispatchOutbound(approvedReply());
    writesAgain($message->conversation);

    $this->actingAs(administrator());
    app(ResolveDelivery::class)->handle($message->public_code, false);

    expect($message->refresh()->status)->toBe(OutboundStatus::Failed)
        ->and(ReplyDraft::query()->open()->exists())->toBeFalse()
        ->and($message->conversation->refresh()->status)->toBe(ConversationStatus::AwaitingUs);
});

it('does not offer a text again in a conversation that was closed', function () {
    resendAnswers(500, []);
    $message = dispatchOutbound(approvedReply());
    $this->actingAs(administrator());
    app(CloseConversation::class)->handle($message->conversation->public_code);
    app(ResolveDelivery::class)->handle($message->public_code, false);

    expect($message->refresh()->status)->toBe(OutboundStatus::Failed)
        ->and(ReplyDraft::query()->open()->exists())->toBeFalse()
        ->and($message->conversation->refresh()->status)->toBe(ConversationStatus::Closed);
});

// Decisions of the administrator.

it('offers a reply that did not leave as a new text, never as the same message', function (int $status) {
    resendAnswers($status, []);
    $message = dispatchOutbound(approvedReply(body: 'Obrigado!'));
    $this->actingAs(administrator());
    app(ResolveDelivery::class)->handle($message->public_code, false);

    $offered = ReplyDraft::query()->proposed()->sole();
    expect($message->refresh()->status)->toBe(OutboundStatus::Failed)
        ->and($message->draft->refresh()->status)->toBe(DraftStatus::Superseded)
        ->and($offered->id)->not->toBe($message->draft_id)
        ->and($offered->body)->toBe('Obrigado!')
        ->and($offered->author_type)->toBe($message->draft->author_type)
        ->and($message->conversation->refresh()->status)->toBe(ConversationStatus::AwaitingUs)
        ->and(AuditEvent::query()->latest('id')->first()->meta)->toBe(['result' => 'did_not_leave'])
        ->and(problems(fn () => app(ResolveDelivery::class)->handle($message->public_code, true)))->toHaveKey('outbound');
    Http::assertSentCount(1);
})->with(['refused' => 400, 'uncertain' => 500]);

it('settles only what is uncertain or refused', function (OutboundStatus $status) {
    $message = approvedReply();
    $message->update(['status' => $status]);
    $this->actingAs(administrator());

    foreach ([true, false] as $left) {
        expect(problems(fn () => app(ResolveDelivery::class)->handle($message->public_code, $left)))->toHaveKey('outbound');
    }

    expect($message->refresh()->status)->toBe($status);
})->with([OutboundStatus::Pending, OutboundStatus::Sending, OutboundStatus::Sent, OutboundStatus::Canceled]);

it('settles an uncertain first contact without sending it again', function (bool $left, OutboundStatus $ended) {
    $conversation = openConversation();
    $message = OutboundMessage::factory()->create(['conversation_id' => $conversation->id, 'dedupe_key' => 'auto:7', 'status' => OutboundStatus::NeedsReview, 'claimed_at' => now()->subHour()]);
    $this->actingAs(administrator());
    app(ResolveDelivery::class)->handle($message->public_code, $left);

    expect($message->refresh()->status)->toBe($ended)
        ->and($message->sent_at?->toDateTimeString())->toBe($left ? '2026-12-22 14:00:00' : null);
    Queue::assertNothingPushed();
})->with([[true, OutboundStatus::Sent], [false, OutboundStatus::Failed]]);

it('rejects a text, also one that was approved and still waits in the queue', function () {
    $message = approvedReply();
    $waiting = proposal(answeredConversation('8'));
    $this->actingAs(administrator());
    app(RejectDraft::class)->handle($message->draft->public_code);
    app(RejectDraft::class)->handle($waiting->public_code);

    expect($message->refresh()->status)->toBe(OutboundStatus::Canceled)
        ->and($message->failure_code)->toBe('rejected')
        ->and($message->draft->refresh()->status)->toBe(DraftStatus::Rejected)
        ->and($waiting->refresh()->status)->toBe(DraftStatus::Rejected)
        ->and(problems(fn () => app(RejectDraft::class)->handle($waiting->public_code)))->toHaveKey('draft');
    Http::fake();
    dispatchOutbound($message);
    Http::assertNothingSent();
});

it('does not take back a reply that is leaving or already left', function (OutboundStatus $status) {
    $message = approvedReply();
    $message->update(['status' => $status]);
    $this->actingAs(administrator());

    expect(problems(fn () => app(RejectDraft::class)->handle($message->draft->public_code)))->toHaveKey('draft')
        ->and(problems(fn () => app(EditDraft::class)->handle($message->draft->public_code, 'Outro texto.')))->toHaveKey('draft')
        ->and($message->refresh()->status)->toBe($status)
        ->and($message->draft->refresh()->status)->toBe(DraftStatus::Approved);
})->with([OutboundStatus::Sending, OutboundStatus::Sent, OutboundStatus::Failed, OutboundStatus::NeedsReview]);

it('turns an edit into a new text of the administrator', function () {
    $draft = proposal(answeredConversation());
    $this->actingAs($admin = administrator());
    $edited = app(EditDraft::class)->handle($draft->public_code, " Obrigado,\r\nmesmo! ");

    expect($draft->refresh()->status)->toBe(DraftStatus::Superseded)
        ->and($draft->body)->toBe('Obrigado!')
        ->and($edited->refresh()->body)->toBe("Obrigado,\nmesmo!")
        ->and($edited->body_hash)->toBe(hash('sha256', "Obrigado,\nmesmo!"))
        ->and($edited->status)->toBe(DraftStatus::Proposed)
        ->and([$edited->author_type, $edited->author_ref])->toBe([ActorType::Admin, (string) $admin->id])
        ->and(OutboundMessage::query()->whereNotNull('draft_id')->exists())->toBeFalse()
        ->and(AuditEvent::query()->sole()->action)->toBe(AuditAction::DraftEdited)
        ->and(app(EditDraft::class)->handle($edited->public_code, "Obrigado,\nmesmo!")->id)->toBe($edited->id);
});

it('takes the approval away from a text that is edited in the queue', function () {
    $message = approvedReply();
    $this->actingAs(administrator());
    app(EditDraft::class)->handle($message->draft->public_code, 'Outro texto.');
    Http::fake();

    expect(dispatchOutbound($message)->status)->toBe(OutboundStatus::Canceled)
        ->and(ReplyDraft::query()->proposed()->sole()->body)->toBe('Outro texto.');
    Http::assertNothingSent();
});

it('refuses an edit that cannot be sent', function (Closure $change, string $body, string $field) {
    $draft = proposal($conversation = answeredConversation());
    $change($conversation, $draft);
    $this->actingAs(administrator());

    expect(problems(fn () => app(EditDraft::class)->handle($draft->public_code, $body)))->toHaveKey($field)
        ->and(ReplyDraft::query()->count())->toBe(1);
})->with([
    'a link' => [fn () => null, 'Veja www.example.test', 'body'],
    'empty' => [fn () => null, ' ', 'body'],
    'too long' => [fn () => null, str_repeat('ab ', 700), 'body'],
    'the person wrote again' => [fn (Conversation $conversation) => personWrites($conversation), 'Outro texto.', 'draft'],
    'rejected' => [fn (Conversation $conversation, ReplyDraft $draft) => $draft->update(['status' => DraftStatus::Rejected]), 'Outro texto.', 'draft'],
    'closed' => [fn (Conversation $conversation) => $conversation->update(['status' => ConversationStatus::Closed]), 'Outro texto.', 'draft'],
    'account removed' => [fn (Conversation $conversation) => $conversation->recipient->update(['subject_id' => null]), 'Outro texto.', 'draft'],
]);

it('shows a held message to the assistant only after an administrator accepts it', function () {
    $message = heldMessage($conversation = openConversation());
    $token = bearer(TokenScope::Support);
    expect(toolAnswer($token, 'get_conversation', ['conversation_code' => $conversation->public_code]))->toBeString();

    $this->actingAs(administrator());
    app(ReleaseInbound::class)->handle($message->public_code);
    auth()->forgetGuards();

    expect($message->refresh()->status)->toBe(InboundStatus::Released)
        ->and($conversation->refresh()->status)->toBe(ConversationStatus::AwaitingUs)
        ->and(toolAnswer($token, 'get_conversation', ['conversation_code' => $conversation->public_code])['messages'][0]['text'])->toBe('Outro endereço.');
});

it('accepts only a held message of a conversation, with a text', function (array $values) {
    $message = heldMessage(openConversation(), $values);
    $this->actingAs(administrator());

    expect(problems(fn () => app(ReleaseInbound::class)->handle($message->public_code)))->toHaveKey('inbound')
        ->and($message->refresh()->status)->toBe($values['status'] ?? InboundStatus::Held);
})->with([
    'no text' => [['filtered_text' => null]],
    'no conversation' => [['conversation_id' => null]],
    'released' => [['status' => InboundStatus::Released]],
    'automatic' => [['status' => InboundStatus::IgnoredAuto]],
    'erased' => [['status' => InboundStatus::Purged]],
]);

it('erases a discarded message and goes back to the one before', function () {
    $conversation = answeredConversation();
    $before = $conversation->last_inbound_id;
    $held = heldMessage($conversation);
    $this->actingAs(administrator());
    app(DiscardInbound::class)->handle($held->public_code);

    expect($held->refresh()->status)->toBe(InboundStatus::Purged)
        ->and([$held->raw_text, $held->filtered_text, $held->sender_hash])->toBe([null, null, null])
        ->and($conversation->refresh()->last_inbound_id)->toBe($before)
        ->and($conversation->status)->toBe(ConversationStatus::AwaitingUs)
        ->and(problems(fn () => app(DiscardInbound::class)->handle($held->public_code)))->toHaveKey('inbound');
});

it('never erases an accepted message', function () {
    $message = InboundMessage::query()->findOrFail(answeredConversation()->last_inbound_id);
    $this->actingAs(administrator());

    expect(problems(fn () => app(DiscardInbound::class)->handle($message->public_code)))->toHaveKey('inbound')
        ->and($message->refresh()->raw_text)->toBe('Achei difícil.');
});

it('fetches again only what was given up', function () {
    $lost = InboundMessage::factory()->create(['conversation_id' => null, 'status' => InboundStatus::Held, 'hold_reason' => HoldReason::ContentUnavailable, 'raw_text' => null, 'filtered_text' => null]);
    heldMessage(openConversation());
    $this->actingAs(administrator());

    expect(app(RefetchInbound::class)->handle())->toBe(1)
        ->and(app(RefetchInbound::class)->handle())->toBe(0)
        ->and([$lost->refresh()->status, $lost->hold_reason])->toBe([InboundStatus::Received, null])
        ->and(AuditEvent::query()->sole()->meta)->toBe(['count' => 1]);
    Queue::assertPushedTimes(FetchInbound::class, 1);
});

/** A message whose text could not be fetched, registered before anything else the test does. */
function lostMessage(): InboundMessage
{
    return InboundMessage::factory()->create(['provider_email_id' => 'email-1', 'conversation_id' => null, 'status' => InboundStatus::Held, 'hold_reason' => HoldReason::ContentUnavailable, 'raw_text' => null, 'filtered_text' => null]);
}

/** The administrator asks for it again and the provider now has the text. */
function arrivesLate(InboundMessage $lost, Conversation $conversation, array $changes = []): InboundMessage
{
    Http::fake(['api.resend.com/emails/receiving/email-1' => Http::response(receivedMail($conversation, ['text' => 'Texto antigo.', ...$changes]))]);
    test()->actingAs(administrator());
    app(RefetchInbound::class)->handle();

    return ingest($lost);
}

it('does not ask again what was settled when an older message arrives late', function (Closure $settle, ConversationStatus $left) {
    $lost = lostMessage();
    resendAnswers();
    $message = approvedReply();
    $this->actingAs(administrator());
    $settle($message);
    $sent = $message->refresh()->status;
    $newest = $message->conversation->last_inbound_id;

    expect(arrivesLate($lost, $message->conversation))->status->toBe(InboundStatus::Released)->conversation_id->toBe($message->conversation_id)
        ->and($message->conversation->refresh())->status->toBe($left)->last_inbound_id->toBe($newest)
        ->and($message->refresh()->status)->toBe($sent)
        ->and(toolAnswer(bearer(TokenScope::Support), 'propose_reply', ['conversation_code' => $message->conversation->public_code, 'body' => 'Outra resposta.']))->toBe('unavailable')
        ->and(ReplyDraft::query()->open()->exists())->toBeFalse();
})->with([
    'answered' => [fn (OutboundMessage $message) => dispatchOutbound($message), ConversationStatus::AwaitingThem],
    'closed' => [fn (OutboundMessage $message) => app(CloseConversation::class)->handle($message->conversation->public_code), ConversationStatus::Closed],
    'asked to stop' => [fn (OutboundMessage $message) => app(RegisterStop::class)->handle($message->conversation->public_code), ConversationStatus::Closed],
]);

it('shows an older message that arrives late to who still has to answer', function () {
    $lost = lostMessage();
    $conversation = answeredConversation();
    $draft = proposal($conversation);
    arrivesLate($lost, $conversation);

    $token = bearer(TokenScope::Support);
    expect($conversation->refresh()->status)->toBe(ConversationStatus::AwaitingUs)
        ->and($draft->refresh()->status)->toBe(DraftStatus::Stale)
        ->and(json_encode(toolAnswer($token, 'get_conversation', ['conversation_code' => $conversation->public_code])))->toContain('Texto antigo.')
        ->and(toolAnswer($token, 'propose_reply', ['conversation_code' => $conversation->public_code, 'body' => 'Obrigado pelas duas!']))->toBeArray();
});

it('takes an approved reply out of the queue when an older message arrives late', function () {
    $lost = lostMessage();
    resendAnswers();
    $message = approvedReply();
    arrivesLate($lost, $message->conversation);

    expect(dispatchOutbound($message))->status->toBe(OutboundStatus::Canceled)->draft->status->toBe(DraftStatus::Stale)
        ->and($message->conversation->refresh()->status)->toBe(ConversationStatus::AwaitingUs);
    Http::assertNotSent(fn ($request): bool => $request->url() === 'https://api.resend.com/emails');
});

it('tells who approved that the reply did not leave, until there is a new proposal', function (bool $dispatched) {
    $lost = lostMessage();
    resendAnswers();
    $message = approvedReply(body: 'Texto aprovado.');
    $conversation = $message->conversation;
    $page = fn () => Livewire::test(ConversationPage::class, ['conversation' => $conversation->public_code]);
    $this->actingAs(administrator());
    $page()->assertDontSee('The approved reply was not sent');
    arrivesLate($lost, $conversation);
    $dispatched && dispatchOutbound($message);
    $page()->assertSee('The approved reply was not sent')->assertSee('Texto aprovado.')->assertDontSee('Approve and send');

    proposal($conversation->refresh());
    $page()->assertDontSee('The approved reply was not sent')->assertDontSee('Texto aprovado.')->assertSee('Approve and send');
})->with(['still in the queue' => false, 'canceled' => true]);

it('says nothing about a reply that did not leave when nobody waits for one', function (Closure $end) {
    $lost = lostMessage();
    resendAnswers();
    $message = approvedReply(body: 'Texto aprovado.');
    arrivesLate($lost, $message->conversation);
    $end($message);

    Livewire::test(ConversationPage::class, ['conversation' => $message->conversation->public_code])->assertDontSee('The approved reply was not sent');
})->with([
    'closed' => fn (OutboundMessage $message) => app(CloseConversation::class)->handle($message->conversation->public_code),
    'text erased' => fn (OutboundMessage $message) => $message->draft->update(['body' => null]),
    'never approved' => fn (OutboundMessage $message) => $message->delete(),
    'uncertain, shown in the history' => fn (OutboundMessage $message) => $message->update(['status' => OutboundStatus::NeedsReview]),
]);

it('asks for review after an older message only while something is still uncertain', function (int $status, ConversationStatus $left) {
    $lost = lostMessage();
    resendAnswers($status, []);
    $message = dispatchOutbound(approvedReply());
    arrivesLate($lost, $message->conversation);

    expect($message->draft->refresh()->status)->toBe(DraftStatus::Stale)
        ->and($message->conversation->refresh()->status)->toBe($left);
})->with(['refused' => [400, ConversationStatus::AwaitingUs], 'uncertain' => [500, ConversationStatus::NeedsAttention]]);

it('keeps a doubtful older message for review without reopening the conversation', function () {
    $lost = lostMessage();
    $conversation = answeredConversation();
    $this->actingAs(administrator());
    app(CloseConversation::class)->handle($conversation->public_code);

    expect(arrivesLate($lost, $conversation, ['from' => 'other@people.example.test'])->status)->toBe(InboundStatus::Held)
        ->and($conversation->refresh()->status)->toBe(ConversationStatus::Closed)
        ->and(Conversation::query()->needsReview()->sole()->id)->toBe($conversation->id);
});

it('closes a conversation, and a new message opens it again', function () {
    $message = approvedReply();
    $conversation = $message->conversation;
    $this->actingAs(administrator());
    app(CloseConversation::class)->handle($conversation->public_code);

    expect($conversation->refresh()->status)->toBe(ConversationStatus::Closed)
        ->and([$message->refresh()->status, $message->failure_code])->toBe([OutboundStatus::Canceled, 'closed'])
        ->and($message->draft->refresh()->status)->toBe(DraftStatus::Rejected);

    writesAgain($conversation);
    expect($conversation->refresh()->status)->toBe(ConversationStatus::AwaitingUs);
});

it('stops every message to a person who asked, at the old and at the new address', function () {
    $message = approvedReply();
    $old = app(Fingerprint::class)->address('old@people.example.test');
    $message->conversation->recipient->update(['address_hash' => $old]);
    $this->actingAs(administrator());
    app(RegisterStop::class)->handle($message->conversation->public_code);
    expect($message->refresh()->status)->toBe(OutboundStatus::Canceled)
        ->and($message->failure_code)->toBe('suppressed');
    Http::fake();
    dispatchOutbound($message);

    expect(Suppression::query()->pluck('reason', 'address_hash')->all())->toEqual([$old => SuppressionReason::Manual, app(Fingerprint::class)->address('person7@people.example.test') => SuppressionReason::Manual])
        ->and($message->refresh()->status)->toBe(OutboundStatus::Canceled)
        ->and($message->conversation->refresh()->status)->toBe(ConversationStatus::Closed);
    Http::assertNothingSent();
});

it('lets nobody but an administrator decide', function (Closure $user, Closure $attempt) {
    $actor = $user();
    $message = approvedReply();
    $message->update(['status' => OutboundStatus::NeedsReview]);
    $held = heldMessage($message->conversation);
    $before = [$message->refresh()->getAttributes(), $held->refresh()->getAttributes(), $message->conversation->refresh()->getAttributes()];
    $actor === null ? auth()->logout() : $this->actingAs($actor);

    expect(fn () => $attempt($message, $held))->toThrow(AuthorizationException::class)
        ->and([$message->refresh()->getAttributes(), $held->refresh()->getAttributes(), $message->conversation->refresh()->getAttributes()])->toBe($before);
})->with([
    'guest' => [fn () => null],
    'ordinary account' => [fn () => User::factory()->create()],
    'support token' => [fn () => supportToken()],
    'routine token' => [fn () => routineToken()],
])->with([
    'reject' => [fn (OutboundMessage $message) => app(RejectDraft::class)->handle($message->draft->public_code)],
    'edit' => [fn (OutboundMessage $message) => app(EditDraft::class)->handle($message->draft->public_code, 'Outro texto.')],
    'release' => [fn (OutboundMessage $message, InboundMessage $held) => app(ReleaseInbound::class)->handle($held->public_code)],
    'discard' => [fn (OutboundMessage $message, InboundMessage $held) => app(DiscardInbound::class)->handle($held->public_code)],
    'refetch' => [fn () => app(RefetchInbound::class)->handle()],
    'resolve' => [fn (OutboundMessage $message) => app(ResolveDelivery::class)->handle($message->public_code, true)],
    'close' => [fn (OutboundMessage $message) => app(CloseConversation::class)->handle($message->conversation->public_code)],
    'stop' => [fn (OutboundMessage $message) => app(RegisterStop::class)->handle($message->conversation->public_code)],
]);
