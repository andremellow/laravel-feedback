<?php

use Andremellow\Feedback\Actions\DispatchOutbound;
use Andremellow\Feedback\Actions\IngestInbound;
use Andremellow\Feedback\Actions\IssueToken;
use Andremellow\Feedback\Enums\ConversationStatus;
use Andremellow\Feedback\Enums\DraftStatus;
use Andremellow\Feedback\Enums\InboundStatus;
use Andremellow\Feedback\Enums\OutboundKind;
use Andremellow\Feedback\Enums\OutboundStatus;
use Andremellow\Feedback\Enums\TemplateVersionStatus;
use Andremellow\Feedback\Enums\TokenScope;
use Andremellow\Feedback\Models\AccessToken;
use Andremellow\Feedback\Models\Approval;
use Andremellow\Feedback\Models\Conversation;
use Andremellow\Feedback\Models\InboundMessage;
use Andremellow\Feedback\Models\OutboundMessage;
use Andremellow\Feedback\Models\Recipient;
use Andremellow\Feedback\Models\ReplyDraft;
use Andremellow\Feedback\Models\Setting;
use Andremellow\Feedback\Models\Template;
use Andremellow\Feedback\Models\TemplateVersion;
use Andremellow\Feedback\Support\Fingerprint;
use Andremellow\Feedback\Tests\RaceTestCase;
use Andremellow\Feedback\Tests\TestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Workbench\App\Audience\TenGroupsAudience;
use Workbench\App\Models\User;

pest()->extend(TestCase::class)->in('Feature', 'Unit');
pest()->extend(RaceTestCase::class)->in('Race');

function administrator(): User
{
    return User::factory()->administrator()->create();
}

function routineToken(): AccessToken
{
    return AccessToken::factory()->create(['admin_id' => (string) administrator()->id]);
}

function supportToken(): AccessToken
{
    return AccessToken::factory()->support()->create(['admin_id' => (string) administrator()->id]);
}

function publishedTemplate(string $key = 'welcome', string $locale = 'pt', string $subject = 'Como foi?'): TemplateVersion
{
    return TemplateVersion::factory()->create([
        'template_id' => Template::factory()->create(['key' => $key, 'locale' => $locale])->id,
        'subject' => $subject,
        'body' => "Oi!\n\nComo foi?\n\n{unsubscribe_url}",
        'status' => TemplateVersionStatus::Published,
    ]);
}

function turnSendingOn(): void
{
    Setting::query()->updateOrCreate(['id' => 1], ['sending_enabled' => true]);
}

/** Resend answers every send with this. */
function resendAnswers(int $status = 200, array $body = ['id' => 'provider-1']): void
{
    Http::fake(['api.resend.com/emails' => Http::response($body, $status)]);
}

function dispatchOutbound(OutboundMessage $message): OutboundMessage
{
    app(DispatchOutbound::class)->handle($message->id);

    return $message->refresh();
}

/** A reply that a person approved, waiting in the queue. */
function approvedReply(string $subjectId = '7', string $body = 'Obrigado!'): OutboundMessage
{
    if (! isset(TenGroupsAudience::$people[$subjectId])) {
        TenGroupsAudience::add($subjectId);
    }

    $recipient = Recipient::factory()->create(['subject_id' => $subjectId, 'address_hash' => app(Fingerprint::class)->address("person{$subjectId}@people.example.test")]);
    $conversation = Conversation::factory()->create(['recipient_id' => $recipient->id, 'segment_key' => 'group_1']);
    $inbound = InboundMessage::factory()->create(['conversation_id' => $conversation->id]);
    $conversation->update(['last_inbound_id' => $inbound->id]);
    $hash = hash('sha256', $body);
    $draft = ReplyDraft::factory()->create(['conversation_id' => $conversation->id, 'based_on_inbound_id' => $inbound->id, 'body' => $body, 'body_hash' => $hash, 'status' => DraftStatus::Approved]);
    Approval::factory()->create(['draft_id' => $draft->id, 'body_hash' => $hash]);

    return OutboundMessage::factory()->create([
        'conversation_id' => $conversation->id,
        'kind' => OutboundKind::Reply,
        'draft_id' => $draft->id,
        'body' => $body,
        'body_hash' => $hash,
        'dedupe_key' => 'reply:'.$draft->id,
    ]);
}

/** A notice of the provider, signed as it signs them. */
function mailNotice(string $type, array $data = [], ?string $id = null, ?string $body = null): TestResponse
{
    $id ??= 'msg_'.Str::random(12);
    $body ??= json_encode(['type' => $type, 'created_at' => now()->toIso8601ZuluString(), 'data' => ['email_id' => 'email-1', 'to' => ['r-'.str_repeat('a', 32).'@reply.example.test'], ...$data]]);
    $time = (string) time();
    $signature = base64_encode(hash_hmac('sha256', "{$id}.{$time}.{$body}", str_repeat('s', 24), true));

    return postNotice($body, ['svix-id' => $id, 'svix-timestamp' => $time, 'svix-signature' => "v1,{$signature}"]);
}

/** @param  array<string, string>  $headers */
function postNotice(string $body, array $headers): TestResponse
{
    $server = ['CONTENT_TYPE' => 'application/json'];

    foreach ($headers as $name => $value) {
        $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
    }

    return test()->call('POST', '/feedback/webhooks/resend', server: $server, content: $body);
}

/** A conversation with account 7, waiting for the person. */
function openConversation(string $subjectId = '7'): Conversation
{
    TenGroupsAudience::add($subjectId);

    return Conversation::factory()->create([
        'recipient_id' => Recipient::factory()->create(['subject_id' => $subjectId, 'address_hash' => app(Fingerprint::class)->address("person{$subjectId}@people.example.test")])->id,
        'segment_key' => 'group_1',
        'reply_token' => bin2hex(random_bytes(16)),
        'status' => ConversationStatus::AwaitingThem,
    ]);
}

/** What Resend answers for a received message of account 7. */
function receivedMail(?Conversation $conversation, array $changes = []): array
{
    $to = 'r-'.($conversation->reply_token ?? str_repeat('0', 32)).'@reply.example.test';

    return [
        'id' => 'email-1',
        'from' => 'Person <person7@people.example.test>',
        'to' => [$to],
        'received_for' => [$to],
        'subject' => 'Re: Como foi?',
        'text' => 'Achei difícil criar o primeiro lembrete.',
        'html' => '<p>never kept</p>',
        'headers' => ['From' => 'Person <person7@people.example.test>'],
        'authentication' => ['spf' => 'pass', 'dkim' => 'pass', 'dmarc' => 'pass'],
        'attachments' => [],
        ...$changes,
    ];
}

/** A registered message whose content the provider has. */
function waitingInbound(?Conversation $conversation, array $changes = [], int $status = 200): InboundMessage
{
    Http::fake(['api.resend.com/emails/receiving/email-1' => Http::response(receivedMail($conversation, $changes), $status)]);

    return InboundMessage::factory()->create(['provider_email_id' => 'email-1', 'conversation_id' => null, 'raw_text' => null, 'filtered_text' => null, 'status' => InboundStatus::Received]);
}

function ingest(InboundMessage $message): InboundMessage
{
    app(IngestInbound::class)->handle($message->id);

    return $message->refresh();
}

/** A token as an assistant holds it. */
function bearer(TokenScope $scope, ?User $owner = null): string
{
    return app(IssueToken::class)->handle($scope, (string) ($owner ?? administrator())->id, 'Assistant')->plainText;
}

function mcp(?string $token, string $method, array $params = []): TestResponse
{
    return test()->postJson('/feedback/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params], [
        'Accept' => 'application/json, text/event-stream',
        ...($token === null ? [] : ['Authorization' => 'Bearer '.$token]),
    ]);
}

function callTool(string $token, string $tool, array $arguments = []): TestResponse
{
    return mcp($token, 'tools/call', ['name' => $tool, 'arguments' => (object) $arguments]);
}

/** What the tool answered: its data, or its fixed error code. */
function toolAnswer(string $token, string $tool, array $arguments = []): array|string
{
    $response = callTool($token, $tool, $arguments);
    // The library answers 400 to a call that reaches no tool.
    expect($response->status())->toBe($response->json('error') === null ? 200 : 400);

    if ($response->json('error') !== null) {
        return $response->json('error.message');
    }

    $text = $response->json('result.content.0.text');

    return $response->json('result.isError') ? $text : json_decode($text, true);
}

/** Account 7 answered its automatic message and waits for us. */
function answeredConversation(string $subjectId = '7', string $text = 'Achei difícil.'): Conversation
{
    $conversation = openConversation($subjectId);
    OutboundMessage::factory()->create([
        'conversation_id' => $conversation->id,
        'template_version_id' => (TemplateVersion::query()->first() ?? publishedTemplate())->id,
        'subject' => 'Como foi?',
        'body' => 'Oi! https://app.example.test/feedback/unsubscribe/secret-link',
        'status' => OutboundStatus::Sent,
        'sent_at' => now()->subDay(),
        'dedupe_key' => 'auto:'.$subjectId,
    ]);
    personWrites($conversation, $text);

    return $conversation->refresh();
}

function personWrites(Conversation $conversation, string $text = 'Mais uma coisa.'): InboundMessage
{
    $message = InboundMessage::factory()->create(['conversation_id' => $conversation->id, 'raw_text' => $text, 'filtered_text' => $text]);
    $conversation->update(['last_inbound_id' => $message->id, 'status' => ConversationStatus::AwaitingUs]);

    return $message;
}

function proposal(Conversation $conversation, string $body = 'Obrigado!'): ReplyDraft
{
    return ReplyDraft::factory()->create(['conversation_id' => $conversation->id, 'based_on_inbound_id' => $conversation->last_inbound_id, 'body' => $body, 'body_hash' => hash('sha256', $body)]);
}
