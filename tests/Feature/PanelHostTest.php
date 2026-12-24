<?php

use Andremellow\Feedback\Data\PanelItem;
use Andremellow\Feedback\Facades\Feedback;
use Andremellow\Feedback\Support\PanelStyles;

it('exposes the panel screens for the menu of the app', function () {
    $this->actingAs(administrator());
    $this->get('/feedback')->assertOk();

    $items = Feedback::panelItems();

    expect($items)->toHaveCount(4)
        ->and(array_map(fn (PanelItem $item): string => $item->key, $items))->toBe(['overview', 'conversations', 'approvals', 'templates'])
        ->and(array_map(fn (PanelItem $item): string => $item->label, $items))->toBe(['Overview', 'Conversations', 'Approvals', 'Texts'])
        ->and($items[0]->route)->toBe('feedback.panel.overview')
        ->and($items[0]->url)->toBe(route('feedback.panel.overview'))
        ->and($items[0]->active)->toBeTrue()
        ->and($items[1]->active)->toBeFalse();

    $this->get('/feedback/conversations')->assertOk();
    expect(Feedback::panelItems()[1]->active)->toBeTrue()
        ->and(Feedback::panelItems()[0]->active)->toBeFalse();

    $conversation = answeredConversation();
    $this->get('/feedback/conversations/'.$conversation->public_code)->assertOk();
    expect(Feedback::panelItems()[1]->active)->toBeTrue();

    $this->get('/feedback/approvals')->assertOk();
    expect(Feedback::panelItems()[2]->active)->toBeTrue();

    $this->get('/feedback/templates')->assertOk();
    expect(Feedback::panelItems()[3]->active)->toBeTrue();
});

it('hides the screens when the panel is off', function () {
    config(['feedback.panel.enabled' => false]);

    expect(Feedback::panelItems())->toBe([]);
});

it('renders inside the layout of the app and keeps the default look', function () {
    $this->actingAs(administrator());
    app('view')->addNamespace('own', __DIR__.'/../Fixtures/views');
    config(['feedback.panel.layout' => 'own::layout']);

    $html = $this->get('/feedback')->assertOk()->getContent();

    expect($html)->toContain('Layout of the app: Overview')
        ->toContain('host-shell')
        ->toContain('/host-app.css')
        ->toContain(route('feedback.assets.panel'))
        ->toContain('feedback-panel')
        ->not->toContain('feedback-nav')
        ->not->toContain('@fluxScripts');

    $this->get(route('feedback.assets.panel'))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/css; charset=UTF-8')
        ->assertSee('.feedback-panel', false);
});

it('keeps empty list rows padded and closed disclosures from spilling out', function () {
    $css = $this->get(route('feedback.assets.panel'))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/css; charset=UTF-8')
        ->getContent();

    expect($css)
        ->toContain(':where(.feedback-list) :where(li.feedback-muted) { padding: 1rem; }')
        ->toContain('.feedback-panel details:not([open]) > :not(summary) { display: none; }');
});

it('loads a host override after the default look', function () {
    $this->actingAs(administrator());
    $override = public_path(PanelStyles::OVERRIDE_PUBLIC_PATH);
    @mkdir(dirname($override), 0777, true);
    file_put_contents($override, ".feedback-panel { outline: 3px solid red; }\n");

    try {
        $html = $this->get('/feedback')->assertOk()->getContent();
        $default = strpos($html, route('feedback.assets.panel'));
        $custom = strpos($html, '/css/feedback.css');

        expect($default)->toBeInt()->toBeLessThan($custom)
            ->and($html)->toContain('/css/feedback.css');
    } finally {
        @unlink($override);
    }
});

it('loads a configured override stylesheet', function () {
    $this->actingAs(administrator());
    config(['feedback.panel.override_stylesheet' => '/css/host-overrides.css']);

    $html = $this->get('/feedback')->assertOk()->getContent();

    expect($html)->toContain(route('feedback.assets.panel'))
        ->toContain('/css/host-overrides.css')
        ->and(strpos($html, route('feedback.assets.panel')))->toBeLessThan(strpos($html, '/css/host-overrides.css'));
});

it('uses the package layout and the default look when the host defines nothing', function () {
    $this->actingAs(administrator());

    $this->get('/feedback')->assertOk()
        ->assertSee(route('feedback.assets.panel'), false)
        ->assertSee('feedback-nav', false)
        ->assertSee('Overview')
        ->assertSee('Conversations')
        ->assertSee('Approvals')
        ->assertSee('Texts');
});
