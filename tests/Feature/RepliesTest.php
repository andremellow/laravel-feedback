<?php

use Andremellow\Feedback\Actions\ApproveReply;
use Andremellow\Feedback\Actions\CancelOutbound;
use Andremellow\Feedback\Actions\ProposeReply;
use Andremellow\Feedback\Enums\ActorType;
use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\ConversationStatus;
use Andremellow\Feedback\Enums\DraftStatus;
use Andremellow\Feedback\Enums\OutboundStatus;
use Andremellow\Feedback\Enums\ToolError;
use Andremellow\Feedback\Exceptions\ProposalRefused;
use Andremellow\Feedback\Jobs\SendOutbound;
use Andremellow\Feedback\Models\Approval;
use Andremellow\Feedback\Models\AuditEvent;
use Andremellow\Feedback\Models\Conversation;
use Andremellow\Feedback\Models\OutboundMessage;
use Andremellow\Feedback\Models\ReplyDraft;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Workbench\App\Models\User;

beforeEach(function () {
    Queue::fake();
    $this->travelTo('2026-12-22 15:00:00');
    turnSendingOn();
});

function propose(Conversation $conversation, string $body = 'Obrigado!'): ReplyDraft
{
    return app(ProposeReply::class)->handle($conversation->public_code, $body);
}

function refusal(Closure $attempt): ?ToolError
{
    try {
        $attempt();
    } catch (ProposalRefused $refused) {
        return $refused->error;
    }

    return null;
}

function approve(ReplyDraft $draft, ?string $hash = null): OutboundMessage
{
    return app(ApproveReply::class)->handle($draft->public_code, $hash ?? $draft->body_hash);
}

function approvalProblem(ReplyDraft $draft, ?string $hash = null): ?string
{
    try {
        approve($draft, $hash);
    } catch (ValidationException $exception) {
        return $exception->errors()['draft'][0];
    }

    return null;
}

it('keeps a proposal for a person to read', function () {
    $conversation = answeredConversation();
    $this->actingAs($token = supportToken());
    $draft = propose($conversation, "Obrigado!\r\nVamos melhorar 🙂 a 1ª tela. ");

    expect($draft->refresh()->body)->toBe("Obrigado!\nVamos melhorar 🙂 a 1ª tela.")
        ->and($draft->body_hash)->toBe(hash('sha256', $draft->body))
        ->and($draft->status)->toBe(DraftStatus::Proposed)
        ->and([$draft->author_type, $draft->author_ref])->toBe([ActorType::Token, $token->id])
        ->and($draft->based_on_inbound_id)->toBe($conversation->last_inbound_id)
        ->and(AuditEvent::query()->sole()->action)->toBe(AuditAction::ReplyProposed);
    Queue::assertNothingPushed();
});

it('keeps one active proposal and at most three between two messages', function () {
    $conversation = answeredConversation();
    $this->actingAs(supportToken());

    foreach (range(1, 3) as $number) {
        propose($conversation, "Texto {$number}");
    }

    expect(ReplyDraft::query()->orderBy('id')->pluck('status')->all())->toBe([DraftStatus::Superseded, DraftStatus::Superseded, DraftStatus::Proposed])
        ->and(refusal(fn () => propose($conversation)))->toBe(ToolError::LimitReached);

    personWrites($conversation);
    expect(refusal(fn () => propose($conversation)))->toBeNull();
});

it('does not replace a text that a person approved or wrote', function (array $draft) {
    $conversation = answeredConversation();
    proposal($conversation)->update($draft);
    $this->actingAs(supportToken());

    expect(refusal(fn () => propose($conversation)))->toBe(ToolError::Unavailable);
})->with([[['status' => DraftStatus::Approved]], [['author_type' => ActorType::Admin]]]);

it('takes a proposal only while the person waits for us', function (Closure $change) {
    $conversation = answeredConversation();
    $change($conversation);
    $this->actingAs(supportToken());

    expect(refusal(fn () => propose($conversation)))->toBe(ToolError::Unavailable)->and(ReplyDraft::query()->count())->toBe(0);
})->with([
    'answered' => fn (Conversation $conversation) => $conversation->update(['status' => ConversationStatus::AwaitingThem]),
    'held message' => fn (Conversation $conversation) => $conversation->update(['status' => ConversationStatus::NeedsAttention]),
    'closed' => fn (Conversation $conversation) => $conversation->update(['status' => ConversationStatus::Closed]),
    'forgotten' => fn (Conversation $conversation) => $conversation->recipient->update(['subject_id' => null]),
]);

it('lets only a support token propose', function (Closure $user) {
    $this->actingAs($user());

    expect(fn () => propose(answeredConversation()))->toThrow(AuthorizationException::class);
})->with(['routine' => fn () => routineToken(), 'administrator' => fn () => administrator()]);

it('refuses a text that leads the person outside', function (string $body) {
    $conversation = answeredConversation();
    $this->actingAs(supportToken());

    expect(refusal(fn () => propose($conversation, $body)))->toBe(ToolError::InvalidText);
})->with([
    'empty' => " \n ",
    'too long' => str_repeat('a', 2001),
    'grows when normalised' => str_repeat('ﷺ', 200),
    'link' => 'Veja https://example.test/a',
    'other scheme' => 'Abra ftp://arquivo',
    'only slashes' => 'Abra //arquivo',
    'mailto' => 'Clique mailto:ana',
    'www' => 'Entre em www exemplo',
    'site' => 'Entre em exemplo.com',
    'site with an odd ending' => 'Entre em exemplo.zzz',
    'site inside a sentence' => 'Entre em sub.exemplo.com.br/login agora',
    'full width site' => 'Entre em ｅｘｅｍｐｌｏ．ｃｏｍ',
    'cyrillic site' => 'Entre em ехаmple.com',
    'bracketed dot' => 'Entre em exemplo[.]com',
    'dot in words' => 'Entre em exemplo [dot] zzz',
    'ponto com' => 'Entre em exemplo ponto com',
    'markdown link' => 'Clique [aqui](exemplo)',
    'email' => 'Escreva para ana@exemplo',
    'full width at' => 'Escreva para ana＠exemplo',
    'arroba' => 'Escreva para ana arroba exemplo',
    'phone' => 'Ligue (11) 91234-5678',
    'eight digits' => 'Código 12345678',
    'eight digits apart' => 'Código 1 2 3 4 5 6 7 8',
    'date' => 'Até 22/12/2026',
    'other digits' => 'Ligue ١٢٣٤٥٦٧٨',
    'address of a machine' => 'Abra 10.0.0.1',
    'html' => 'Oi <b>pessoa</b>',
    'open tag' => 'Oi <img src=x',
    'entity' => 'Oi &#104;ttp',
    'zero width' => "exem\u{200B}plo",
    'direction' => "Oi \u{202E}moc",
    'soft hyphen' => "exem\u{00AD}plo",
    'tag characters' => "Oi \u{E0041}",
    'hangul filler' => "Oi \u{3164}",
    'control' => "Oi \x07",
    'broken text' => "Oi \xC3\x28",
]);

it('accepts ordinary words', function (string $body) {
    $conversation = answeredConversation();
    $this->actingAs(supportToken());

    expect(refusal(fn () => propose($conversation, $body)))->toBeNull();
})->with([
    'Oi! Obrigado por contar. O que faltou para criar o primeiro lembrete?',
    'Temos 3 planos: R$ 9,90, R$ 19,90 e R$ 29,90. Qual ficou confuso?',
    "Entendi.\n\n- Lista\n- Lembrete às 10:30 e/ou 11:00\n\nFaz sentido? ❤️",
    'Fique tranquilo, i.e. nada mudou em 2026.',
    'Prefere tela < 6 polegadas & mais leve?',
    'Este é o ponto. Com isso, a lista fica pronta.',
    str_repeat('a', 2000),
]);

it('queues the exact text that an administrator approved', function () {
    $conversation = answeredConversation();
    $draft = proposal($conversation, 'Obrigado pela ajuda!');
    $this->actingAs($admin = administrator());
    $message = approve($draft);

    expect($message->refresh())
        ->status->toBe(OutboundStatus::Pending)
        ->subject->toBe('Re: Como foi?')
        ->body->toBe('Obrigado pela ajuda!')
        ->body_hash->toBe($draft->body_hash)
        ->dedupe_key->toBe('reply:'.$draft->id)
        ->and($draft->refresh()->status)->toBe(DraftStatus::Approved)
        ->and(Approval::query()->sole())
        ->approved_by->toBe((string) $admin->id)
        ->body_hash->toBe($draft->body_hash)
        ->expires_at->toDateTimeString()->toBe('2026-12-22 15:10:00')
        ->consumed_at->toBeNull();
    Queue::assertPushed(SendOutbound::class, 1);

    resendAnswers();
    expect(dispatchOutbound($message)->status)->toBe(OutboundStatus::Sent)
        ->and($draft->refresh()->status)->toBe(DraftStatus::Sent)
        ->and($conversation->refresh()->status)->toBe(ConversationStatus::AwaitingThem);
    Http::assertSent(fn ($request) => $request['to'] === ['person7@people.example.test'] && $request['subject'] === 'Re: Como foi?' && str_contains($request['text'], 'Obrigado pela ajuda!'));
});

it('lets nobody but an administrator approve', function (Closure $user) {
    $draft = proposal(answeredConversation());
    $this->actingAs($user());

    expect(fn () => approve($draft))->toThrow(AuthorizationException::class)->and(OutboundMessage::query()->count())->toBe(1);
})->with([
    'routine token' => fn () => routineToken(),
    'support token' => fn () => supportToken(),
    'ordinary person' => fn () => User::factory()->create(),
]);

it('refuses an approval that no longer matches', function (Closure $change, string $problem, ?string $hash = null) {
    $draft = proposal(answeredConversation());
    $change($draft);
    $this->actingAs(administrator());

    expect(approvalProblem($draft, $hash))->toBe(__("feedback::panel.approvals.problems.{$problem}"))
        ->and(OutboundMessage::query()->count())->toBe(1)
        ->and(Approval::query()->count())->toBe(0);
    Queue::assertNothingPushed();
})->with([
    'other text on the screen' => [fn () => null, 'changed', str_repeat('0', 64)],
    'no fingerprint' => [fn () => null, 'changed', ''],
    'text changed under the fingerprint' => [fn (ReplyDraft $draft) => $draft->update(['body' => 'Outro']), 'changed'],
    'the person wrote again' => [fn (ReplyDraft $draft) => personWrites($draft->conversation), 'new_message'],
    'replaced' => [fn (ReplyDraft $draft) => $draft->update(['status' => DraftStatus::Superseded]), 'gone'],
    'rejected' => [fn (ReplyDraft $draft) => $draft->update(['status' => DraftStatus::Rejected]), 'gone'],
    'already approved' => [fn (ReplyDraft $draft) => $draft->update(['status' => DraftStatus::Approved]), 'gone'],
    'closed' => [fn (ReplyDraft $draft) => $draft->conversation->update(['status' => ConversationStatus::Closed]), 'gone'],
    'forgotten' => [fn (ReplyDraft $draft) => $draft->conversation->recipient->update(['subject_id' => null]), 'gone'],
    'sending is off' => [fn () => config(['feedback.resend.send_key' => null]), 'sending_off'],
]);

it('does not send after the approval expires, and a new approval sends the same message', function () {
    resendAnswers();
    $draft = proposal(answeredConversation());
    $this->actingAs(administrator());
    $message = approve($draft);
    $this->travel(11)->minutes();

    expect(dispatchOutbound($message)->status)->toBe(OutboundStatus::Canceled)->and($draft->refresh()->status)->toBe(DraftStatus::Proposed);
    Http::assertNothingSent();

    $again = approve($draft);
    expect($again->id)->toBe($message->id)
        ->and(dispatchOutbound($again)->status)->toBe(OutboundStatus::Sent)
        ->and(OutboundMessage::query()->count())->toBe(2);
    Http::assertSentCount(1);
});

it('does not send when the person writes after the approval', function () {
    resendAnswers();
    $draft = proposal($conversation = answeredConversation());
    $this->actingAs(administrator());
    $message = approve($draft);
    personWrites($conversation);

    expect(dispatchOutbound($message)->status)->toBe(OutboundStatus::Canceled);
    Http::assertNothingSent();
    expect(approvalProblem($draft->refresh()))->not->toBeNull();
});

it('never brings back a message that left or may have left', function (OutboundStatus $status) {
    $draft = proposal(answeredConversation());
    $this->actingAs(administrator());
    approve($draft)->update(['status' => $status]);
    $draft->refresh()->update(['status' => DraftStatus::Proposed]);

    expect(approvalProblem($draft))->toBe(__('feedback::panel.approvals.problems.gone'))
        ->and(OutboundMessage::query()->latest('id')->first()->status)->toBe($status);
})->with([OutboundStatus::Sent, OutboundStatus::Sending, OutboundStatus::NeedsReview, OutboundStatus::Failed]);

it('gives a canceled reply back to the approvals', function () {
    $draft = proposal(answeredConversation());
    $this->actingAs(administrator());
    app(CancelOutbound::class)->handle(approve($draft), 'canceled');

    expect($draft->refresh()->status)->toBe(DraftStatus::Proposed)->and(approvalProblem($draft))->toBeNull();
});

it('keeps an approval between 1 and 10 minutes', function (mixed $minutes, string $until) {
    config(['feedback.approval_minutes' => $minutes]);
    $this->actingAs(administrator());
    approve(proposal(answeredConversation()));

    expect(Approval::query()->sole()->expires_at->toTimeString())->toBe($until);
})->with([[0, '15:01:00'], [5, '15:05:00'], [600, '15:10:00']]);
