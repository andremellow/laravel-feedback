<?php

use Andremellow\Feedback\Contracts\AudienceProvider;
use Andremellow\Feedback\Data\Contact;
use Andremellow\Feedback\Data\Evaluation;
use Andremellow\Feedback\Data\SegmentDefinition;
use Andremellow\Feedback\Enums\ContactPolicy;
use Andremellow\Feedback\Enums\EvaluationOutcome;
use Andremellow\Feedback\Services\SegmentService;

function segment(string $key = 'quiet', string $label = 'Quiet', string $description = 'Quiet for more than 15 days.', ContactPolicy $contact = ContactPolicy::Email, ?string $template = 'quiet'): SegmentDefinition
{
    return new SegmentDefinition($key, $label, $description, $contact, $template);
}

it('accepts a group described in words', function () {
    expect(segment()->description)->toBe('Quiet for more than 15 days.');
});

it('refuses descriptions that could carry personal data', function (string $description) {
    segment(description: $description);
})->with([
    'empty' => ' ',
    'email' => 'Friends of ana@example.test',
    'link' => 'See https://example.test/list',
    'www' => 'See www.example.test',
    'long number' => 'Account 123456789',
    'phone with separators' => 'Call (11) 91234-5678',
])->throws(InvalidArgumentException::class);

it('refuses unsafe keys without repeating them', function (string $key) {
    try {
        segment(key: $key);
        $this->fail('The key was accepted.');
    } catch (InvalidArgumentException $exception) {
        expect($exception->getMessage())->not->toContain(trim($key) ?: 'nothing');
    }
})->with(['Upper', 'ana@example.test', 'with space', "line\n", 'user_12345678']);

it('needs a template for a group contacted by email', function () {
    segment(template: null);
})->throws(InvalidArgumentException::class, 'needs a template key');

it('does not need a template for a group that is only reported', function () {
    expect(segment(contact: ContactPolicy::ReportOnly, template: null)->templateKey)->toBeNull();
});

it('refuses evaluations with free text', function () {
    expect(fn () => Evaluation::reportOnly('Ana left'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Evaluation::eligible(['Ana Souza' => true]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new Evaluation(EvaluationOutcome::Eligible, null, ['name' => 'Ana']))->toThrow(InvalidArgumentException::class);
});

it('hides the contact from dumps', function () {
    expect(print_r(new Contact('ana@example.test', 'pt', 'Ana'), true))->not->toContain('ana@example.test')->not->toContain('Ana');
});

it('lists the ten groups of a second app in the declared order', function () {
    expect(array_keys(app(SegmentService::class)->all()))->toBe(array_map(fn (int $n) => "group_{$n}", range(1, 10)))
        ->and(app(SegmentService::class)->find('nope'))->toBeNull();
});

it('refuses two groups with the same key', function () {
    $audience = Mockery::mock(AudienceProvider::class);
    $audience->shouldReceive('segments')->andReturn([segment(), segment()]);

    (new SegmentService($audience))->all();
})->throws(InvalidArgumentException::class, 'declared twice');

it('explains a missing audience provider', function (mixed $value) {
    config(['feedback.audience_provider' => $value]);
    app(AudienceProvider::class);
})->with([null, stdClass::class])->throws(RuntimeException::class, 'feedback.audience_provider');
