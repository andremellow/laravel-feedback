<?php

use Andremellow\Feedback\Data\Contact;
use Andremellow\Feedback\Enums\ConversationStatus;
use Andremellow\Feedback\Enums\DraftStatus;
use Andremellow\Feedback\Enums\HoldReason;
use Andremellow\Feedback\Enums\InboundStatus;
use Andremellow\Feedback\Enums\OutboundStatus;
use Andremellow\Feedback\Exceptions\MailGatewayUnavailable;
use Andremellow\Feedback\Jobs\FetchInbound;
use Andremellow\Feedback\Models\InboundMessage;
use Andremellow\Feedback\Models\OutboundMessage;
use Andremellow\Feedback\Models\ReplyDraft;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Workbench\App\Audience\TenGroupsAudience;

it('releases an authenticated reply to the assistant, filtered', function () {
    $conversation = openConversation();
    $message = ingest(waitingInbound($conversation, [
        'text' => "Achei difícil. Me liga: (11) 91234-5678\n\nEm ter., 22 de dez. de 2026 às 10:00, Ana <hello@reply.example.test> escreveu:\n> Oi!",
        'attachments' => [['id' => '1', 'filename' => 'photo.jpg'], ['id' => '2', 'filename' => 'cv.pdf']],
    ]));

    expect($message)->status->toBe(InboundStatus::Released)->hold_reason->toBeNull()->attachment_count->toBe(2)
        ->filtered_text->toBe('Achei difícil. Me liga: [phone]')
        ->raw_text->toContain('91234-5678')
        ->and($conversation->refresh())->status->toBe(ConversationStatus::AwaitingUs)->last_inbound_id->toBe($message->id);
    // Neither the text, nor the address, nor the HTML is readable in the database.
    $row = json_encode(DB::table('feedback_inbound_messages')->first(), JSON_UNESCAPED_UNICODE);

    foreach (['difícil', '91234', 'people.example.test', 'never kept', 'photo.jpg'] as $private) {
        expect($row)->not->toContain($private);
    }
});

it('holds what is doubtful for a person to look at', function (array $changes, HoldReason $reason) {
    $conversation = openConversation();
    $message = ingest(waitingInbound($conversation, $changes));

    expect($message)->status->toBe(InboundStatus::Held)->hold_reason->toBe($reason)->raw_text->not->toBe('')
        ->and($conversation->refresh())->status->toBe(ConversationStatus::NeedsAttention)->last_inbound_id->toBe($message->id);
})->with([
    'no authentication' => [['authentication' => null], HoldReason::AuthenticationNotPassed],
    'DMARC failed' => [['authentication' => ['spf' => 'pass', 'dkim' => 'pass', 'dmarc' => 'fail']], HoldReason::AuthenticationNotPassed],
    'DMARC written in a header by the sender' => [['authentication' => ['dmarc' => null], 'headers' => ['Authentication-Results' => 'dmarc=pass']], HoldReason::AuthenticationNotPassed],
    'another sender' => [['from' => 'other@people.example.test'], HoldReason::SenderMismatch],
    'two addresses in the sender' => [['from' => '"person7@people.example.test" <other@people.example.test>'], HoldReason::SenderMismatch],
    'sender with a list' => [['from' => 'other@people.example.test, person7@people.example.test'], HoldReason::SenderMismatch],
    'no sender' => [['from' => ''], HoldReason::SenderMismatch],
    'only HTML' => [['text' => null], HoldReason::NoText],
    'only a quote' => [['text' => "> Oi!\n> Como foi?"], HoldReason::NoText],
]);

it('knows the person by the old and by the new address', function (string $from) {
    $conversation = openConversation();
    TenGroupsAudience::add('7', contact: new Contact('new@people.example.test'));

    expect(ingest(waitingInbound($conversation, ['from' => $from]))->status)->toBe(InboundStatus::Released);
})->with(['new@people.example.test', 'PERSON7@people.example.test']);

it('holds a reply when the app no longer has a contact for the account', function () {
    $conversation = openConversation();
    $message = waitingInbound($conversation);
    TenGroupsAudience::reset();

    expect(ingest($message))->status->toBe(InboundStatus::Held)->hold_reason->toBe(HoldReason::ContactUnavailable);
});

it('ignores automatic answers without touching the conversation', function (array $headers) {
    $conversation = openConversation();
    $message = ingest(waitingInbound($conversation, ['headers' => $headers]));

    expect($message->status)->toBe(InboundStatus::IgnoredAuto)
        ->and($conversation->refresh())->status->toBe(ConversationStatus::AwaitingThem)->last_inbound_id->toBeNull();
})->with([
    [['Auto-Submitted' => 'auto-replied']],
    [['Precedence' => 'bulk']],
    [['X-Autoreply' => 'yes']],
]);

it('keeps a message of no conversation apart', function () {
    expect(ingest(waitingInbound(null)))->status->toBe(InboundStatus::Unmatched)->conversation_id->toBeNull();
});

it('finds the conversation by the envelope address', function () {
    $conversation = openConversation();
    $message = waitingInbound($conversation, ['to' => ['Ana <hello@reply.example.test>']]);

    expect(ingest($message)->conversation_id)->toBe($conversation->id);
});

it('makes earlier proposals and approvals worthless', function () {
    Queue::fake();
    turnSendingOn();
    $reply = approvedReply();
    $proposed = ReplyDraft::factory()->create(['conversation_id' => $reply->conversation_id]);
    ingest(waitingInbound($reply->conversation));

    expect($proposed->refresh()->status)->toBe(DraftStatus::Stale)
        ->and(dispatchOutbound($reply))->status->toBe(OutboundStatus::Canceled)->failure_code->toBe('new_message')
        ->draft->status->toBe(DraftStatus::Stale);
});

it('works once for each message', function () {
    $conversation = openConversation();
    $message = ingest(waitingInbound($conversation));
    $conversation->update(['status' => ConversationStatus::Closed]);
    ingest($message);

    expect($conversation->refresh()->status)->toBe(ConversationStatus::Closed);
    Http::assertSentCount(1);
});

it('keeps nothing written by a forgotten account', function () {
    $conversation = openConversation();
    $conversation->recipient->update(['subject_id' => null]);
    $message = ingest(waitingInbound($conversation));

    expect($message)->status->toBe(InboundStatus::Purged)->raw_text->toBeNull()->filtered_text->toBeNull()->from_hash->toBeNull()
        ->and(InboundMessage::query()->count())->toBe(1);
});

it('waits a day for a message the provider cannot find', function () {
    $message = waitingInbound(openConversation(), status: 404);

    expect(fn () => ingest($message))->toThrow(MailGatewayUnavailable::class)->and($message->refresh()->status)->toBe(InboundStatus::Received);

    $this->travel(25)->hours();
    expect(ingest($message))->status->toBe(InboundStatus::Held)->hold_reason->toBe(HoldReason::ContentUnavailable);
});

it('tries again later when the provider is down', function () {
    $message = waitingInbound(openConversation(), status: 503);
    $job = new FetchInbound($message->id);

    expect(fn () => ingest($message))->toThrow(MailGatewayUnavailable::class)
        ->and($message->refresh()->status)->toBe(InboundStatus::Received)
        ->and($job)->tries->toBe(3)->backoff->toBe([60, 300])->timeout->toBeLessThan(90)
        ->and(OutboundMessage::query()->count())->toBe(0);
});

it('leaves to a person what could not be fetched for a whole day', function () {
    $message = waitingInbound(openConversation(), status: 503);

    (new FetchInbound($message->id))->failed(new RuntimeException);
    expect($message->refresh()->status)->toBe(InboundStatus::Received);

    $this->travel(25)->hours();
    (new FetchInbound($message->id))->failed(null);
    expect($message->refresh())->status->toBe(InboundStatus::Held)->hold_reason->toBe(HoldReason::ContentUnavailable);
});

it('cuts a huge message', function () {
    $message = ingest(waitingInbound(openConversation(), ['text' => str_repeat('olá mundo ', 50000)]));

    expect($message->status)->toBe(InboundStatus::Released)->and(mb_strlen($message->raw_text))->toBe(20000);
});
