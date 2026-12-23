<?php

use Andremellow\Feedback\Data\Contact;
use Andremellow\Feedback\Enums\ActorType;
use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Exceptions\MissingConfiguration;
use Andremellow\Feedback\Models\AccessToken;
use Andremellow\Feedback\Models\Approval;
use Andremellow\Feedback\Models\AuditEvent;
use Andremellow\Feedback\Models\Conversation;
use Andremellow\Feedback\Models\InboundMessage;
use Andremellow\Feedback\Models\OutboundMessage;
use Andremellow\Feedback\Models\QuotaCounter;
use Andremellow\Feedback\Models\Recipient;
use Andremellow\Feedback\Models\ReplyDraft;
use Andremellow\Feedback\Models\Setting;
use Andremellow\Feedback\Models\Suppression;
use Andremellow\Feedback\Models\Template;
use Andremellow\Feedback\Models\TemplateVersion;
use Andremellow\Feedback\Models\WebhookEvent;
use Andremellow\Feedback\Services\AuditService;
use Andremellow\Feedback\Services\SettingService;
use Andremellow\Feedback\Support\Fingerprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Workbench\App\Models\User;

it('creates every model in a table of the package', function (string $model) {
    $row = $model::factory()->create()->refresh();

    expect($row->getTable())->toStartWith('feedback_')
        ->and(Schema::getColumnListing($row->getTable()))->toContain(...$row->getFillable());
})->with([
    AccessToken::class, Approval::class, AuditEvent::class, Conversation::class, InboundMessage::class, OutboundMessage::class,
    QuotaCounter::class, Recipient::class, ReplyDraft::class, Setting::class, Suppression::class, Template::class,
    TemplateVersion::class, WebhookEvent::class,
]);

it('holds the unique keys that stop a second message', function (string $model, array $same) {
    $model::factory()->create($same);
    $model::factory()->create($same);
})->with([
    'one automatic message per account' => [OutboundMessage::class, ['dedupe_key' => 'auto:7']],
    'one automatic message per address' => [OutboundMessage::class, ['address_guard' => 'auto:abc']],
    'one row per provider message' => [OutboundMessage::class, ['provider_message_id' => 'm1']],
    'one recipient per account' => [Recipient::class, ['subject_id' => '7']],
    'one row per received email' => [InboundMessage::class, ['provider_email_id' => 'e1']],
    'one row per notice' => [WebhookEvent::class, ['provider_event_id' => 'msg_1']],
    'one block per address' => [Suppression::class, ['address_hash' => str_repeat('a', 64)]],
    'one template per language' => [Template::class, ['key' => 'welcome', 'locale' => 'pt']],
    'one counter per period' => [QuotaCounter::class, ['period' => '2026-12-22']],
])->throws(UniqueConstraintViolationException::class);

it('keeps message contents encrypted at rest', function () {
    $draft = ReplyDraft::factory()->create(['body' => 'secret words']);
    $inbound = InboundMessage::factory()->create(['raw_text' => 'secret words', 'filtered_text' => 'secret words']);
    $outbound = OutboundMessage::factory()->create(['body' => 'secret words']);

    foreach ([[$draft, 'body'], [$inbound, 'raw_text'], [$inbound, 'filtered_text'], [$outbound, 'body']] as [$row, $column]) {
        expect($row->refresh()->getRawOriginal($column))->not->toContain('secret')->and($row->{$column})->toBe('secret words');
    }
});

it('recognises an address in any letter case and never mixes it with a token', function () {
    $fingerprint = app(Fingerprint::class);

    expect($fingerprint->address(' Ana@Example.TEST '))->toBe($fingerprint->address('ana@example.test'))
        ->and($fingerprint->address('x'))->not->toBe($fingerprint->token('x'))
        ->and($fingerprint->address('ana@example.test'))->not->toBe(hash('sha256', 'ana@example.test'));
});

it('refuses to work without a strong fingerprint key', function (mixed $key) {
    config(['feedback.hash_key' => $key]);
    app(Fingerprint::class)->address('ana@example.test');
})->with([null, '', 'short'])->throws(MissingConfiguration::class);

it('audits the actor by reference', function () {
    $audit = app(AuditService::class);
    expect($audit->record(AuditAction::Unsubscribed, 'ABC')->actor_type)->toBe(ActorType::System);

    $admin = administrator();
    $this->actingAs($admin);
    expect($audit->record(AuditAction::SendingEnabled))->actor_type->toBe(ActorType::Admin)->actor_ref->toBe((string) $admin->id);
});

it('audits an ordinary person as the system', function () {
    $this->actingAs(User::factory()->create());

    expect(app(AuditService::class)->record(AuditAction::Unsubscribed))->actor_type->toBe(ActorType::System)->actor_ref->toBeNull();
});

it('refuses personal data anywhere in the audit', function (?string $code, array $meta) {
    app(AuditService::class)->record(AuditAction::ToolCalled, $code, $meta);
})->with([
    'address as value' => [null, ['note' => 'ana@example.test']],
    'name as value' => [null, ['note' => 'Ana Souza']],
    'phone as value' => [null, ['note' => '11912345678']],
    'phone as number' => [null, ['count' => 11912345678]],
    'address as key' => [null, ['ana@example.test' => 1]],
    'address as subject' => ['ana@example.test', []],
    'phone as subject' => ['11912345678', []],
])->throws(InvalidArgumentException::class);

it('accepts a public code with a long run of digits in the audit', function () {
    expect(app(AuditService::class)->record(AuditAction::Unsubscribed, '01KD1234567890123456789ABC')->exists)->toBeTrue();
});

it('hides personal data from dumps, JSON and queues', function () {
    $contact = new Contact('ana@example.test', 'pt', 'Ana');

    expect(json_encode($contact).print_r($contact, true))->not->toContain('ana@example.test')->not->toContain('=> Ana')
        ->and(fn () => serialize($contact))->toThrow(LogicException::class)
        ->and(ReplyDraft::factory()->create()->toArray())->not->toHaveKey('body')
        ->and(InboundMessage::factory()->create()->toArray())->not->toHaveKeys(['raw_text', 'filtered_text']);
});

it('keeps a single row of settings, with sending off by default', function () {
    $settings = app(SettingService::class);
    expect($settings->sendingEnabled())->toBeFalse();

    $settings->setSending(true);
    $settings->setSending(false);
    $settings->setSending(true);

    expect($settings->sendingEnabled())->toBeTrue()->and(Setting::query()->pluck('id')->all())->toBe([1]);
});

it('runs on the database the suite was asked for', function () {
    expect(DB::connection()->getDriverName())->toBe(env('FEEDBACK_TEST_CONNECTION'));
});
