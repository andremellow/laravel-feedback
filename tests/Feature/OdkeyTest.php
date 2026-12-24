<?php

use Andremellow\Feedback\Enums\TemplateVersionStatus;
use Andremellow\Feedback\Livewire\Overview;
use Andremellow\Feedback\Livewire\TemplateEditor;
use Andremellow\Feedback\Models\TemplateVersion;
use Andremellow\Feedback\Services\SettingService;
use Andremellow\Feedback\Support\PanelNavigation;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Odkey\Laravel\Crypto\ServiceKey;
use Odkey\Laravel\Models\OdkeyDevice;
use Odkey\Laravel\Odkey;
use Odkey\Laravel\Support\Wire;

/*
 * Publishing a text waits for the administrator's iPhone (odkey/laravel). The relay is faked
 * here; the iPhone's key is made in memory for each test.
 */

beforeEach(function () {
    [$key] = ServiceKey::generate();
    config([
        'feedback.odkey.enabled' => true,
        'odkey.relay_url' => 'https://relay.test',
        'odkey.service' => ['id' => 'svc-feedback-test', 'name' => 'Feedback test', 'key' => $key],
    ]);
    app()->forgetInstance(Odkey::class);

    $this->admin = administrator();
    $this->actingAs($this->admin);
    $this->iphone = openssl_pkey_new(['ec' => ['curve_name' => 'prime256v1']]);
    $this->sent = [];
    $this->answer = null;

    Http::fake(function (Request $request) {
        $path = parse_url($request->url(), PHP_URL_PATH);
        if ($request->method() === 'POST' && $path === '/v1/requests') {
            $this->sent[] = $request->data();

            return Http::response(['id' => $request->data()['id'], 'expires_at' => $request->data()['expires_at']], 201);
        }
        if ($request->method() === 'GET' && str_ends_with($path, '/response')) {
            return $this->answer === null ? Http::response(null, 204) : Http::response($this->answer);
        }

        return Http::response(['error' => 'not_found'], 404);
    });
});

function linkIphone(object $test): OdkeyDevice
{
    return OdkeyDevice::create([
        'owner_type' => $test->admin->getMorphClass(), 'owner_id' => $test->admin->getKey(),
        'link_id' => (string) Str::ulid(), 'iphone_id' => 'iphone-test', 'name' => 'Test iPhone',
        'public_key' => preg_replace('/-----[^-]+-----|\s+/', '', openssl_pkey_get_details($test->iphone)['key']),
        'short_code' => '123 456', 'linked_at' => now(),
    ]);
}

/** What the iPhone answers, signed with its key. */
function iphoneAnswers(object $test, string $decision): void
{
    $id = end($test->sent)['id'];
    $ttl = $decision === 'approved' ? 60 : null;
    openssl_sign(Wire::response($id, $decision, $ttl), $signature, $test->iphone, OPENSSL_ALGO_SHA256);
    $test->answer = array_filter(['request_id' => $id, 'decision' => $decision, 'ttl_granted' => $ttl,
        'response_signature' => base64_encode($signature)], fn ($v) => $v !== null);
}

function draftEditor(): Testable
{
    return Livewire::withQueryParams(['key' => 'welcome'])->test(TemplateEditor::class)
        ->set('form.locale', 'pt')->set('form.subject', 'Como foi?')->set('form.body', "Oi!\n\n{unsubscribe_url}");
}

it('publishes a text only after the iPhone approved exactly it, once', function () {
    linkIphone($this);

    $page = draftEditor()->call('publish')->assertHasNoErrors()->assertSee('Approve on your iPhone');
    expect(TemplateVersion::query()->count())->toBe(0)
        ->and($this->sent)->toHaveCount(1)
        ->and($this->sent[0]['body'])->toMatchArray(['action' => 'feedback.template.publish', 'policy' => 'once', 'summary' => 'Publish the text "welcome" (pt)']);

    // Still deciding: nothing runs.
    $page->call('odkeyCheck')->assertSee('Approve on your iPhone');

    iphoneAnswers($this, 'approved');
    $page->call('odkeyCheck')->assertSet('odkeyApproval', null);

    // The browser runs publish again; this time the approval is spent and the text goes out.
    $page->call('publish')->assertHasNoErrors()->assertRedirect();
    expect(TemplateVersion::query()->sole()->status)->toBe(TemplateVersionStatus::Published)
        ->and($this->sent)->toHaveCount(1);
});

it('does not use the approval for a changed text', function () {
    linkIphone($this);
    $page = draftEditor()->call('publish');
    iphoneAnswers($this, 'approved');
    $page->call('odkeyCheck');

    $this->answer = null;
    $page->set('form.subject', 'Outro assunto')->call('publish')->assertSee('Approve on your iPhone');
    expect(TemplateVersion::query()->count())->toBe(0)->and($this->sent)->toHaveCount(2);
});

it('says so when the iPhone denies, and publishes nothing', function () {
    linkIphone($this);
    $page = draftEditor()->call('publish');
    iphoneAnswers($this, 'denied');

    $page->call('odkeyCheck')->assertSee('Not approved on the iPhone. Nothing changed.');
    expect(TemplateVersion::query()->count())->toBe(0);
});

it('asks to link an iPhone first', function () {
    draftEditor()->call('publish')->assertSee('Link your iPhone first');
    expect(TemplateVersion::query()->count())->toBe(0)->and($this->sent)->toBe([]);
});

it('shows the Security screen only when the app does not link the iPhone itself', function () {
    $keys = fn () => array_map(fn ($item) => $item->key, app(PanelNavigation::class)->items());

    expect($keys())->toContain('security');

    config(['feedback.odkey.pairing_ui' => false]);
    expect($keys())->not->toContain('security');

    config(['feedback.odkey.enabled' => false, 'feedback.odkey.pairing_ui' => true]);
    expect($keys())->not->toContain('security');
});

it('turns sending on only after the iPhone approved it, and turns it off without asking', function () {
    linkIphone($this);
    $settings = app(SettingService::class);

    $page = Livewire::test(Overview::class)->call('turnOn')->assertSee('Approve on your iPhone');
    expect($settings->sendingEnabled())->toBeFalse()
        ->and($this->sent[0]['body'])->toMatchArray(['action' => 'feedback.sending.on', 'summary' => 'Turn on sending feedback emails']);

    iphoneAnswers($this, 'approved');
    $page->call('odkeyCheck')->assertSet('odkeyApproval', null);
    $page->call('turnOn');
    expect($settings->sendingEnabled())->toBeTrue();

    $page->call('turnOff');
    expect($settings->sendingEnabled())->toBeFalse()->and($this->sent)->toHaveCount(1);
});
