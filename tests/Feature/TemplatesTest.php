<?php

use Andremellow\Feedback\Actions\PublishTemplate;
use Andremellow\Feedback\Actions\SaveTemplateDraft;
use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\TemplateVersionStatus;
use Andremellow\Feedback\Models\AuditEvent;
use Andremellow\Feedback\Models\TemplateVersion;
use Andremellow\Feedback\Services\TemplateService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Workbench\App\Models\User;

const BODY = "Oi!\n\n{unsubscribe_url}";

function saveDraft(string $subject = 'Como foi?', string $body = BODY, string $locale = 'pt'): TemplateVersion
{
    return app(SaveTemplateDraft::class)->handle('welcome', $locale, $subject, $body);
}

it('writes, edits and publishes a text as fixed versions', function () {
    $admin = administrator();
    $this->actingAs($admin);

    $first = saveDraft();
    expect(saveDraft('Outro assunto')->id)->toBe($first->id);
    app(PublishTemplate::class)->handle($first->id);

    $second = saveDraft('Assunto novo');
    expect($second)->version->toBe(2)->status->toBe(TemplateVersionStatus::Draft)
        ->and(app(TemplateService::class)->publishedFor('welcome', 'pt')->subject)->toBe('Outro assunto');

    app(PublishTemplate::class)->handle($second->id);

    expect($first->refresh())->status->toBe(TemplateVersionStatus::Retired)->subject->toBe('Outro assunto')->published_by->toBe((string) $admin->id)
        ->and($second->refresh()->status)->toBe(TemplateVersionStatus::Published)
        ->and(AuditEvent::query()->where('action', AuditAction::TemplatePublished)->count())->toBe(2);
});

it('never changes a published text', function () {
    publishedTemplate()->update(['subject' => 'Changed']);
})->throws(LogicException::class);

it('refuses to publish twice', function () {
    $this->actingAs(administrator());
    app(PublishTemplate::class)->handle(publishedTemplate()->id);
})->throws(ValidationException::class);

it('refuses to publish an incomplete text', function (string $subject, string $body, string $field) {
    $this->actingAs(administrator());
    $version = saveDraft($subject, $body);

    try {
        app(PublishTemplate::class)->handle($version->id);
        $this->fail('It was published.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field)
            ->and($exception->errors()[$field][0])->not->toContain('feedback::')
            ->and($version->refresh()->status)->toBe(TemplateVersionStatus::Draft);
    }
})->with([
    'no unsubscribe link' => ['Oi', 'Oi!', 'body'],
    'unknown marker' => ['Oi', 'Oi {name}! {unsubscribe_url}', 'body'],
    'marker in the subject' => ['Oi {name}', BODY, 'subject'],
    'two lines in the subject' => ["Oi\r\nBcc: ana@example.test", BODY, 'subject'],
]);

it('refuses a draft that does not fit', function (string $field, array $changes) {
    $this->actingAs(administrator());
    $input = [...['key' => 'welcome', 'locale' => 'pt', 'subject' => 'Oi', 'body' => 'Oi', 'purpose' => null], ...$changes];

    expect(fn () => app(SaveTemplateDraft::class)->handle(...$input))
        ->toThrow(fn (ValidationException $exception) => expect(array_keys($exception->errors()))->toBe([$field]));
    expect(TemplateVersion::query()->count())->toBe(0);
})->with([
    'long subject' => ['subject', ['subject' => str_repeat('a', 151)]],
    'long body' => ['body', ['body' => str_repeat('a', 5001)]],
    'long purpose' => ['purpose', ['purpose' => str_repeat('a', 256)]],
    'strange language' => ['locale', ['locale' => 'klingon-very-long']],
    'language with a space' => ['locale', ['locale' => 'pt BR']],
    'strange key' => ['key', ['key' => 'Welcome!']],
]);

it('treats two ways of writing a language as one', function () {
    $this->actingAs(administrator());

    expect(saveDraft(locale: 'pt-BR')->id)->toBe(saveDraft('Outro', locale: 'pt_br')->id);
});

it('lets only an administrator write or publish', function (Closure $actor) {
    $draft = TemplateVersion::factory()->create();

    if (($user = $actor()) !== null) {
        $this->actingAs($user);
    }

    expect(fn () => saveDraft())->toThrow(AuthorizationException::class)
        ->and(fn () => app(PublishTemplate::class)->handle($draft->id))->toThrow(AuthorizationException::class);
})->with([
    'nobody' => fn () => null,
    'ordinary person' => fn () => User::factory()->create(),
    'routine token' => routineToken(...),
    'support token' => supportToken(...),
]);

it('picks the language of the person and falls back to the default', function (?string $locale, string $expected) {
    publishedTemplate('welcome', 'pt', 'Português');
    publishedTemplate('welcome', 'en', 'English');

    expect(app(TemplateService::class)->publishedFor('welcome', $locale)->subject)->toBe($expected);
})->with([['en', 'English'], ['en_US', 'English'], ['EN-gb', 'English'], ['pt_BR', 'Português'], ['fr', 'Português'], [null, 'Português']]);
