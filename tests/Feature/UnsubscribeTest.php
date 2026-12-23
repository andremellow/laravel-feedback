<?php

use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\SuppressionReason;
use Andremellow\Feedback\Models\AuditEvent;
use Andremellow\Feedback\Models\Recipient;
use Andremellow\Feedback\Models\Suppression;
use Andremellow\Feedback\Services\SuppressionService;
use Andremellow\Feedback\Support\UnsubscribeLink;
use Illuminate\Http\Request;

function unsubscribeUrl(Recipient $recipient): string
{
    return app(UnsubscribeLink::class)->for($recipient->public_code);
}

it('asks first and only then unsubscribes', function () {
    $recipient = Recipient::factory()->create();

    $this->get(unsubscribeUrl($recipient))->assertOk()->assertSee('Sim, quero me descadastrar')->assertHeader('X-Robots-Tag', 'noindex')->assertHeader('Referrer-Policy', 'no-referrer');
    expect(Suppression::query()->count())->toBe(0);

    $this->post(unsubscribeUrl($recipient))->assertOk()->assertSee('você saiu da lista');
    expect(Suppression::query()->sole())->address_hash->toBe($recipient->address_hash)->reason->toBe(SuppressionReason::Unsubscribed);
});

it('accepts the one click of the mail provider, without session or CSRF token, and counts it once', function () {
    $recipient = Recipient::factory()->create();

    $this->post(unsubscribeUrl($recipient), ['List-Unsubscribe' => 'One-Click'])->assertOk()->assertCookieMissing('laravel_session');
    $this->post(unsubscribeUrl($recipient), ['List-Unsubscribe' => 'One-Click'])->assertOk();

    expect(Suppression::query()->count())->toBe(1)
        ->and(AuditEvent::query()->where('action', AuditAction::Unsubscribed)->sole()->subject_code)->toBe($recipient->public_code);
    expect(app('router')->getRoutes()->getByName('feedback.unsubscribe.store')->gatherMiddleware())->toBe(['throttle:feedback-unsubscribe']);
});

it('refuses a link that was changed', function (Closure $change) {
    [$one, $other] = Recipient::factory()->count(2)->create();
    $url = $change(unsubscribeUrl($one), $one, $other);

    $this->get($url)->assertForbidden();
    $this->post($url)->assertForbidden();
    expect(Suppression::query()->count())->toBe(0);
})->with([
    'no signature' => fn (string $url) => strtok($url, '?'),
    'array as signature' => fn (string $url) => strtok($url, '?').'?signature[]=1',
    'another person' => fn (string $url, Recipient $one, Recipient $other) => str_replace($one->public_code, $other->public_code, $url),
]);

it('keeps old links working when the key of the app changes', function () {
    $url = unsubscribeUrl(Recipient::factory()->create());
    config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
    $this->travel(5)->years();

    $this->get($url)->assertOk();
});

it('never takes the address of the link from the request', function () {
    config(['app.url' => 'https://app.example.test/base/']);
    $this->app->instance('request', Request::create('https://evil.example.test/anything'));
    app('url')->setRequest(app('request'));

    expect(unsubscribeUrl(Recipient::factory()->create()))->toStartWith('https://app.example.test/base/feedback/unsubscribe/');
});

it('does not let a stranger use up the attempts of a person', function () {
    $url = unsubscribeUrl(Recipient::factory()->create());

    foreach (range(1, 20) as $attempt) {
        $this->get(strtok($url, '?'))->assertForbidden();
    }

    $this->get($url)->assertOk();
});

it('speaks the language of the person', function () {
    $this->get(unsubscribeUrl(Recipient::factory()->create(['locale' => 'en_US'])))->assertSee('Yes, unsubscribe me');
});

it('limits repeated requests', function () {
    $url = unsubscribeUrl(Recipient::factory()->create());

    foreach (range(1, 10) as $attempt) {
        $this->get($url)->assertOk();
    }

    $this->get($url)->assertTooManyRequests();
});

it('keeps a stronger block over an unsubscribe', function () {
    $suppressions = app(SuppressionService::class);
    $hash = str_repeat('a', 64);

    expect($suppressions->block($hash, SuppressionReason::Unsubscribed))->toBeTrue()
        ->and($suppressions->block($hash, SuppressionReason::Complained))->toBeFalse()
        ->and($suppressions->block($hash, SuppressionReason::Unsubscribed))->toBeFalse()
        ->and($suppressions->reasonFor($hash))->toBe(SuppressionReason::Complained);
});
