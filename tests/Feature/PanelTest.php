<?php

use Andremellow\Feedback\Data\Evaluation;
use Andremellow\Feedback\Enums\ActorType;
use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\ConversationFilter;
use Andremellow\Feedback\Enums\ConversationStatus;
use Andremellow\Feedback\Enums\DraftStatus;
use Andremellow\Feedback\Enums\HoldReason;
use Andremellow\Feedback\Enums\InboundStatus;
use Andremellow\Feedback\Enums\OutboundStatus;
use Andremellow\Feedback\Enums\SuppressionReason;
use Andremellow\Feedback\Enums\TokenScope;
use Andremellow\Feedback\Jobs\SendOutbound;
use Andremellow\Feedback\Livewire\Approvals;
use Andremellow\Feedback\Livewire\ConversationPage;
use Andremellow\Feedback\Livewire\Conversations;
use Andremellow\Feedback\Livewire\Overview;
use Andremellow\Feedback\Livewire\TemplateEditor;
use Andremellow\Feedback\Livewire\Templates;
use Andremellow\Feedback\Models\AccessToken;
use Andremellow\Feedback\Models\Approval;
use Andremellow\Feedback\Models\AuditEvent;
use Andremellow\Feedback\Models\Conversation;
use Andremellow\Feedback\Models\InboundMessage;
use Andremellow\Feedback\Models\OutboundMessage;
use Andremellow\Feedback\Models\QuotaCounter;
use Andremellow\Feedback\Models\ReplyDraft;
use Andremellow\Feedback\Models\Setting;
use Andremellow\Feedback\Models\Template;
use Andremellow\Feedback\Models\TemplateVersion;
use Andremellow\Feedback\Tests\Fixtures\OfficeOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Workbench\App\Audience\TenGroupsAudience;
use Workbench\App\Models\User;

beforeEach(function () {
    Queue::fake();
    $this->travelTo('2026-12-22 15:00:00');
    // A view that loads something by itself fails here.
    Model::preventLazyLoading();
});

afterEach(fn () => Model::preventLazyLoading(false));

/** Everything the panel can show, at once. */
function busyPanel(): Conversation
{
    publishedTemplate();
    $conversation = answeredConversation(text: 'Achei <b>difícil</b>.');
    InboundMessage::factory()->create(['conversation_id' => $conversation->id, 'status' => InboundStatus::Held, 'hold_reason' => HoldReason::SenderMismatch, 'raw_text' => 'De outro lugar', 'filtered_text' => 'De outro lugar', 'attachment_count' => 2]);
    InboundMessage::factory()->create(['conversation_id' => null, 'status' => InboundStatus::Unmatched, 'raw_text' => 'Sem conversa', 'filtered_text' => null]);
    InboundMessage::factory()->create(['conversation_id' => null, 'status' => InboundStatus::Held, 'hold_reason' => HoldReason::ContentUnavailable, 'raw_text' => null, 'filtered_text' => null]);
    $draft = ReplyDraft::factory()->create(['conversation_id' => $conversation->id, 'body' => 'Antiga', 'status' => DraftStatus::Superseded]);
    OutboundMessage::factory()->create(['conversation_id' => $conversation->id, 'draft_id' => $draft->id, 'dedupe_key' => 'reply:'.$draft->id, 'body' => 'Antiga', 'status' => OutboundStatus::NeedsReview]);
    proposal($conversation, 'Obrigado pela resposta!');
    bearer(TokenScope::Support);

    return $conversation;
}

/** @return array<string, string> Every page of the panel. */
function panelPages(): array
{
    $conversation = busyPanel();
    $template = Template::query()->firstOrFail();

    return [
        'overview' => '/feedback',
        'templates' => '/feedback/templates',
        'new text' => '/feedback/templates/new?key=welcome',
        'text' => "/feedback/templates/{$template->id}",
        'approvals' => '/feedback/approvals',
        'waiting' => '/feedback/conversations',
        'review' => '/feedback/conversations?filter=review',
        'answered' => '/feedback/conversations?filter=answered',
        'all' => '/feedback/conversations?filter=all',
        'conversation' => "/feedback/conversations/{$conversation->public_code}",
    ];
}

/** All the words of a language file, by key. */
function words(string $language): array
{
    return Arr::dot(require __DIR__."/../../lang/{$language}/panel.php");
}

// Who may enter.

it('opens every page to an administrator, in both languages', function (string $locale) {
    app()->setLocale($locale);
    $pages = panelPages();
    $this->actingAs(administrator());

    foreach ($pages as $name => $url) {
        $html = $this->get($url)->assertOk()->getContent();
        expect($html)->not->toMatch('/feedback::|panel\.[a-z_]+\./', $name)->toContain('lang="'.str_replace('_', '-', $locale).'"');
    }
})->with(['en', 'pt_BR', 'pt']);

it('refuses everybody else', function (Closure $user, int|string $answer) {
    $pages = panelPages();
    $user = $user();
    auth()->logout();
    Route::get('/login', fn () => 'login')->name('login');

    if ($user !== null) {
        $this->actingAs($user);
    }

    foreach ($pages as $url) {
        $response = $this->get($url);
        is_int($answer) ? $response->assertStatus($answer) : $response->assertRedirect($answer);
        expect($response->getContent())->not->toContain('Obrigado');
    }
})->with([
    'guest' => [fn () => null, '/login'],
    'ordinary account' => [fn () => User::factory()->create(), 403],
]);

it('never accepts a token as a session', function (TokenScope $scope) {
    $pages = panelPages();
    $token = bearer($scope);
    Route::get('/login', fn () => 'login')->name('login');

    foreach ($pages as $url) {
        $this->withToken($token)->get($url)->assertRedirect('/login');
    }

    $this->actingAs(AccessToken::query()->latest('id')->firstOrFail());
    foreach ([Overview::class, Templates::class, TemplateEditor::class, Approvals::class, Conversations::class] as $component) {
        Livewire::test($component)->assertForbidden();
    }
})->with(TokenScope::cases());

it('checks the permission again on every request of an open page', function () {
    $conversation = answeredConversation();
    $draft = proposal($conversation);
    turnSendingOn();
    $this->actingAs($admin = administrator());
    $page = Livewire::test(ConversationPage::class, ['conversation' => $conversation->public_code]);
    $admin->update(['is_admin' => false]);

    $page->call('approve', $draft->public_code, $draft->body_hash)->assertForbidden();
    expect($draft->refresh()->status)->toBe(DraftStatus::Proposed);
});

it('repeats the middleware the app chose on the requests of Livewire', function () {
    $this->actingAs(administrator());
    $html = $this->get('/feedback')->assertOk()->getContent();
    preg_match('/wire:snapshot="([^"]+)"/', $html, $snapshot);
    preg_match('~data-update-uri="([^"]+)"~', $html, $uri);
    $payload = ['components' => [['snapshot' => html_entity_decode($snapshot[1]), 'updates' => (object) [], 'calls' => [['path' => '', 'method' => 'turnOn', 'params' => []]]]]];
    $headers = ['X-Livewire' => '1'];

    auth()->logout();
    Livewire::flushState();
    $this->postJson($uri[1], $payload, $headers)->assertUnauthorized();

    // Livewire does not know this one by itself.
    $this->actingAs(administrator());
    OfficeOnly::$away = true;
    Livewire::flushState();
    $this->postJson($uri[1], $payload, $headers)->assertStatus(418);
    expect(Setting::query()->where('sending_enabled', true)->exists())->toBeFalse();

    OfficeOnly::$away = false;
    Livewire::flushState();
    $this->postJson($uri[1], $payload, $headers)->assertOk();
    expect(Setting::query()->where('sending_enabled', true)->exists())->toBeTrue();
});

it('keeps the pages out of caches, frames and search', function () {
    $this->actingAs(administrator());
    $response = $this->get('/feedback')->assertOk()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'same-origin')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('answers 404 to what does not exist', function (string $path) {
    $this->actingAs(administrator());
    $this->get('/feedback/'.$path)->assertNotFound();
})->with(['conversations/01jfzzzzzzzzzzzzzzzzzzzzzz', 'conversations/7', 'templates/999', 'templates/x']);

it('uses the stylesheet and the layout of the app', function () {
    $this->actingAs(administrator());
    config(['feedback.panel.stylesheet' => '/build/feedback.css']);
    $this->get('/feedback')->assertSee('href="/build/feedback.css"', false)
        ->assertDontSee(route('feedback.assets.panel'), false);

    $this->withoutVite();
    config(['feedback.panel.stylesheet' => 'resources/css/feedback.css']);
    $this->get('/feedback')->assertOk()->assertDontSee('<link rel="stylesheet" href="resources', false);

    app('view')->addNamespace('own', __DIR__.'/../Fixtures/views');
    config(['feedback.panel.layout' => 'own::layout', 'feedback.panel.stylesheet' => null]);
    $this->get('/feedback')->assertOk()
        ->assertSee('<title>Layout of the app: Overview</title>', false)
        ->assertSee('host-shell', false)
        ->assertSee('/host-app.css', false)
        ->assertSee('Sending')
        ->assertDontSee('feedback-nav', false);
});

it('keeps who the person is out of the state the browser holds', function () {
    $conversation = busyPanel();
    $this->actingAs(administrator());
    $html = $this->get("/feedback/conversations/{$conversation->public_code}")->assertOk()->getContent();
    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $snapshots);

    expect($html)->toContain('person7@people.example.test')->toContain('Achei &lt;b&gt;difícil&lt;/b&gt;.')->not->toContain('<b>difícil');
    foreach (['people.example.test', 'Planted Name', 'Achei', 'Obrigado'] as $private) {
        expect(implode('', $snapshots[1]))->not->toContain($private);
    }
});

it('names nobody in the lists', function () {
    $pages = panelPages();
    $this->actingAs(administrator());

    foreach (['overview', 'approvals', 'waiting', 'review', 'answered', 'all'] as $name) {
        expect($this->get($pages[$name])->getContent())->not->toContain('people.example.test')->not->toContain('Planted Name');
    }
});

// Overview.

it('turns sending on and off', function () {
    $this->actingAs(administrator());
    Livewire::test(Overview::class)->call('turnOn')->assertSee('Sending is on.')->assertSee('Turn sending off');
    expect(Setting::query()->sole()->sending_enabled)->toBeTrue();
    Livewire::test(Overview::class)->call('turnOff')->assertSee('Sending is off.');
    expect(Setting::query()->sole()->sending_enabled)->toBeFalse();
});

it('says what is missing before sending can be turned on', function () {
    config(['feedback.resend.send_key' => null]);
    $this->actingAs(administrator());
    Livewire::test(Overview::class)->assertSee('Sending cannot be turned on')->call('turnOn')->assertHasErrors('sending');
    expect(Setting::query()->where('sending_enabled', true)->exists())->toBeFalse();
});

it('shows the report, the quota, the alert and the tokens', function () {
    TenGroupsAudience::add('1', 'group_1', Evaluation::eligible(['has_app' => true]));
    TenGroupsAudience::add('2', 'group_10', Evaluation::reportOnly('active_team'));
    QuotaCounter::query()->create(['period' => '2026-12-22', 'kind' => 'account', 'count' => 61]);
    bearer(TokenScope::Routine);
    $this->actingAs(administrator());

    Livewire::test(Overview::class)
        ->assertSeeInOrder(['E-mail use needs your attention', '61 of 100', 'Group 1', 'By has app', 'Group 10', 'active team', 'daily routine', 'Valid until'])
        ->assertSee('Whole account today');
});

it('counts one and many with the right words', function (string $locale, string $one, string $many) {
    app()->setLocale($locale);
    answeredConversation('1');
    $this->actingAs(administrator());
    Livewire::test(Overview::class)->assertSee($one)->assertDontSee($many);
    answeredConversation('2');
    Livewire::test(Overview::class)->assertSee($many)->assertDontSee($one);
})->with([['en', 'person waiting for a reply', 'people waiting for a reply'], ['pt_BR', 'pessoa esperando resposta', 'pessoas esperando resposta']]);

it('calls the codes of the app by the names the app gives', function () {
    TenGroupsAudience::add('1', 'group_1', Evaluation::eligible(['has_app' => true]));
    Lang::get('feedback::panel.codes');
    Lang::addLines(['panel.codes.has_app' => 'phone app installed'], 'en', 'feedback');
    $this->actingAs(administrator());

    Livewire::test(Overview::class)->assertSee('By phone app installed')->assertDontSee('has app');
});

it('shows what the last run did, or would have done', function () {
    TenGroupsAudience::add('1');
    publishedTemplate();
    $token = bearer(TokenScope::Routine);
    $this->actingAs($admin = administrator());
    Livewire::test(Overview::class)->assertSee('has not run yet');

    foreach ([[['segment_key' => 'group_1'], 'group Group 1, 1 would receive'], [[], 'group all, 1 would receive']] as [$arguments, $words]) {
        toolAnswer($token, 'run_first_contact', $arguments);
        $this->actingAs($admin);
        Livewire::test(Overview::class)->assertSee('Last simulation')->assertSee($words);
        auth()->forgetGuards();
    }

    turnSendingOn();
    toolAnswer($token, 'run_first_contact');
    $this->actingAs($admin);
    Livewire::test(Overview::class)->assertSee('Last run')->assertSee('group all, 1 put in the queue');
});

// Texts.

it('writes, edits and publishes a text', function () {
    $this->actingAs(administrator());
    Livewire::test(Templates::class)->assertSee('"Group 1" has no text in use');
    Livewire::withQueryParams(['key' => 'welcome'])->test(TemplateEditor::class)
        ->assertSet('form.key', 'welcome')
        ->set('form.locale', 'pt')
        ->set('form.subject', 'Como foi?')
        ->set('form.body', "Oi! <script>\n{unsubscribe_url}")
        ->assertSee('Oi! <script>')
        ->assertDontSee('<script>', false)
        ->assertSee('[unsubscribe link]')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect('/feedback/templates/'.Template::query()->sole()->id);

    $template = Template::query()->sole();
    $page = Livewire::test(TemplateEditor::class, ['template' => $template->id])->assertSee('Draft saved.')->assertSet('form.subject', 'Como foi?')->call('publish')->assertHasNoErrors()->assertSee('in use: version 1');
    $page->call('publish')->assertHasErrors('body')->assertSee('already published');
    expect($template->versions()->count())->toBe(1);

    $page->set('form.subject', 'E agora?')->call('save')->assertHasNoErrors()->assertSee('Draft saved.');
    expect($template->versions()->pluck('subject')->all())->toBe(['Como foi?', 'E agora?'])
        ->and($template->publishedVersion()->first()->subject)->toBe('Como foi?');
    Livewire::test(Templates::class)->assertDontSee('"Group 1" has no text in use')->assertSee('"Group 3" has no text in use');
});

it('refuses a text that cannot be used, next to its field', function () {
    $this->actingAs(administrator());
    $page = Livewire::test(TemplateEditor::class);
    $page->set('form.key', 'Not Valid')->call('save')->assertHasErrors('form.key');
    $page->set('form.key', 'welcome')->set('form.subject', 'Oi')->set('form.body', 'No link')->call('publish')->assertHasErrors('body')->assertSee('Include {unsubscribe_url}');
});

it('shows locale and purpose errors next to their fields', function (array $input, string $field, string $message) {
    $this->actingAs(administrator());
    Livewire::test(TemplateEditor::class)
        ->set('form.key', 'welcome')
        ->set('form.subject', 'Oi')
        ->set('form.locale', $input['locale'] ?? 'pt')
        ->set('form.purpose', $input['purpose'] ?? '')
        ->call('save')
        ->assertHasErrors($field)
        ->assertSee($message);
})->with([
    'empty language' => [['locale' => ''], 'form.locale', 'The locale field is required.'],
    'strange language' => [['locale' => 'pt BR'], 'form.locale', 'The locale field format is invalid.'],
    'long purpose' => [['purpose' => str_repeat('a', 256)], 'form.purpose', 'The purpose field must not be greater than 255 characters.'],
]);

it('does not write over a text that already exists', function () {
    publishedTemplate();
    $this->actingAs(administrator());
    Livewire::test(TemplateEditor::class)->set('form.key', 'welcome')->set('form.locale', 'PT')->set('form.body', 'Outro')->call('save')->assertHasErrors('form.key')->assertSee('There is already a text');
    expect(TemplateVersion::query()->count())->toBe(1);
});

it('never lets the browser choose another text or conversation', function (string $component, array $parameters, string $property, mixed $value) {
    publishedTemplate();
    $conversation = answeredConversation();
    $this->actingAs(administrator());
    $parameters = array_map(fn (mixed $parameter) => $parameter === 'code' ? $conversation->public_code : $parameter, $parameters);

    expect(fn () => Livewire::test($component, $parameters)->set($property, $value))->toThrow(CannotUpdateLockedPropertyException::class);
})->with([
    'text' => [TemplateEditor::class, [], 'templateId', 1],
    'conversation' => [ConversationPage::class, ['conversation' => 'code'], 'code', 'other'],
]);

it('keeps the code of an existing text even when the browser sends another', function () {
    $version = publishedTemplate();
    $this->actingAs(administrator());
    Livewire::test(TemplateEditor::class, ['template' => $version->template_id])->set('form.key', 'other')->set('form.subject', 'Novo')->call('save')->assertHasNoErrors();
    expect(Template::query()->sole()->key)->toBe('welcome');
});

it('sends a test only to the administrator who asks, also while sending is off', function () {
    resendAnswers();
    $version = publishedTemplate();
    $this->actingAs($admin = administrator());
    Livewire::test(TemplateEditor::class, ['template' => $version->template_id])->call('test')->assertHasNoErrors()->assertSee('Test sent to your e-mail.');

    Http::assertSentCount(1);
    Http::assertSent(fn ($request): bool => $request['to'] === [$admin->email] && ! str_contains($request['text'], '{unsubscribe_url}') && str_contains(json_encode($request['reply_to']), str_repeat('0', 32)));
    expect(OutboundMessage::query()->exists())->toBeFalse()
        ->and(QuotaCounter::query()->where('kind', 'total')->value('count'))->toBe(1)
        ->and(AuditEvent::query()->latest('id')->first()->action)->toBe(AuditAction::TemplateTested);
});

it('says why a test did not go out', function (Closure $change, string $words) {
    Http::fake(['api.resend.com/emails' => Http::response(['name' => 'daily_quota_exceeded'], 429)]);
    $version = publishedTemplate();
    $this->actingAs($admin = administrator());
    $change($admin, $version);
    Livewire::test(TemplateEditor::class, ['template' => $version->template_id])->call('test')->assertSee($words);
})->with([
    'provider' => [fn () => null, 'The test did not go out: the daily quota of the provider ended.'],
    'our limit' => [fn () => QuotaCounter::query()->create(['period' => '2026-12-22', 'kind' => 'total', 'count' => 40]), 'limit was reached'],
    'no address' => [fn (User $admin) => $admin->email = '', 'no valid e-mail address'],
    'incomplete' => [fn (User $admin, TemplateVersion $version) => TemplateVersion::query()->whereKey($version->id)->update(['subject' => '']), 'Finish the subject'],
    'not configured' => [fn () => config(['feedback.resend.send_key' => null]), 'not configured yet'],
]);

// Approvals and conversations.

it('approves the exact text on the screen', function () {
    turnSendingOn();
    $draft = proposal($conversation = answeredConversation());
    $this->actingAs($admin = administrator());
    Livewire::test(Approvals::class)->assertSee('Obrigado!')->assertSee($conversation->public_code);
    Livewire::test(ConversationPage::class, ['conversation' => $conversation->public_code])
        ->assertSee('Achei difícil.')
        ->assertSeeHtml("approve('{$draft->public_code}', '{$draft->body_hash}')")
        ->call('approve', $draft->public_code, $draft->body_hash)
        ->assertHasNoErrors()
        ->assertSee('Approved. The reply is on its way out.')
        ->assertSee('Approved, on its way out')
        ->assertSeeHtml('wire:poll.5s')
        ->assertDontSee('Approve and send');

    expect(Approval::query()->sole()->approved_by)->toBe((string) $admin->id)
        ->and(OutboundMessage::query()->whereNotNull('draft_id')->sole()->body)->toBe('Obrigado!');
    Queue::assertPushedTimes(SendOutbound::class, 1);
    Livewire::test(Approvals::class)->assertSee('No reply is waiting');
});

it('approves nothing when the page is old', function (Closure $change, string $words) {
    turnSendingOn();
    $draft = proposal($conversation = answeredConversation());
    $this->actingAs(administrator());
    $page = Livewire::test(ConversationPage::class, ['conversation' => $conversation->public_code]);
    $change($conversation, $draft);
    $page->call('approve', $draft->public_code, $draft->body_hash)->assertHasErrors('draft')->assertSee($words);
    expect(Approval::query()->exists())->toBeFalse();
    Queue::assertNothingPushed();
})->with([
    'another text' => [fn (Conversation $conversation, ReplyDraft $draft) => $draft->fresh()->update(['body' => 'X', 'body_hash' => hash('sha256', 'X')]), 'The text changed'],
    'new message' => [fn (Conversation $conversation) => personWrites($conversation), 'The person wrote again'],
    'sending off' => [fn () => Setting::query()->update(['sending_enabled' => false]), 'Sending is off'],
]);

it('edits a text, which then needs an approval of its own', function () {
    turnSendingOn();
    $draft = proposal($conversation = answeredConversation());
    $this->actingAs(administrator());
    Livewire::test(ConversationPage::class, ['conversation' => $conversation->public_code])
        ->call('edit')->assertSet('form.body', 'Obrigado!')
        ->set('form.body', 'Veja www.example.test')->call('saveEdit')->assertHasErrors('body')->assertSee('without web addresses')
        ->set('form.body', '')->call('saveEdit')->assertHasErrors('form.body')
        ->set('form.body', 'Muito obrigado!')->call('saveEdit')->assertHasNoErrors()
        ->assertSet('form.draft', null)->assertSee('It still needs your approval')->assertSee('Muito obrigado!')->assertSee('written by an administrator');

    expect($draft->refresh()->status)->toBe(DraftStatus::Superseded)
        ->and(ReplyDraft::query()->proposed()->sole()->author_type)->toBe(ActorType::Admin);
    Queue::assertNothingPushed();
});

it('rejects, closes and stops', function () {
    $draft = proposal($conversation = answeredConversation());
    $this->actingAs(administrator());
    $page = Livewire::test(ConversationPage::class, ['conversation' => $conversation->public_code]);
    $page->call('reject', $draft->public_code)->assertSee('The text will not be sent')->assertDontSee('Approve and send');
    $page->call('close')->assertSee('Conversation closed')->assertDontSee('Close conversation');
    $page->call('stop')->assertSee('We will not write to this person again')->assertSee('asked us to stop')->assertDontSee('Person asked to stop');
    expect($conversation->refresh()->status)->toBe(ConversationStatus::Closed);
});

it('shows why an approved reply came back', function () {
    $message = approvedReply();
    $message->update(['status' => OutboundStatus::Canceled, 'failure_code' => 'approval_expired']);
    $message->draft->update(['status' => DraftStatus::Proposed]);
    $this->actingAs(administrator());
    Livewire::test(ConversationPage::class, ['conversation' => $message->conversation->public_code])->assertSee('the approval is older than 10 minutes')->assertSee('Approve and send');
});

it('accepts or discards a held message', function () {
    $conversation = busyPanel();
    $held = InboundMessage::query()->where('hold_reason', HoldReason::SenderMismatch)->sole();
    $this->actingAs(administrator());
    $page = Livewire::test(ConversationPage::class, ['conversation' => $conversation->public_code])->assertSee('came from another address')->assertSee('has attachment');
    $page->call('release', $held->public_code)->assertSee('Message accepted.')->assertDontSee('came from another address');
    $page->call('discard', $held->public_code)->assertHasErrors('inbound');

    $loose = InboundMessage::query()->where('status', InboundStatus::Unmatched)->sole();
    Livewire::withQueryParams(['filter' => 'review'])->test(Conversations::class)->assertSee('Sem conversa')->call('discard', $loose->public_code)->assertSee('Message discarded.')
        ->assertDontSee('Sem conversa')->call('fetchAgain')->assertSee('Fetching one message again.')->assertDontSee('Try to fetch');
    expect($loose->refresh()->raw_text)->toBeNull();
});

it('settles an uncertain send', function () {
    $conversation = busyPanel();
    $uncertain = OutboundMessage::query()->uncertain()->sole();
    $this->actingAs(administrator());
    Livewire::test(ConversationPage::class, ['conversation' => $conversation->public_code])->assertSee($uncertain->public_code)
        ->call('resolve', $uncertain->public_code, true)->assertSee('Noted.')->call('resolve', $uncertain->public_code, true)->assertHasErrors('outbound');
    expect($uncertain->refresh()->status)->toBe(OutboundStatus::Sent);
});

it('puts each conversation in its filter', function () {
    $waiting = answeredConversation('1');
    $answered = answeredConversation('2');
    $answered->update(['status' => ConversationStatus::AwaitingThem]);
    $this->actingAs(administrator());
    $silent = openConversation('3');
    OutboundMessage::factory()->create(['conversation_id' => $silent->id, 'dedupe_key' => 'auto:3', 'status' => OutboundStatus::Sent, 'sent_at' => now()]);

    foreach (['waiting' => [$waiting], 'review' => [], 'answered' => [$waiting, $answered], 'all' => [$waiting, $answered, $silent], 'nonsense' => [$waiting]] as $filter => $expected) {
        $page = Livewire::withQueryParams(['filter' => $filter])->test(Conversations::class)->assertOk();
        foreach ([$waiting, $answered, $silent] as $conversation) {
            in_array($conversation, $expected, true) ? $page->assertSee($conversation->public_code) : $page->assertDontSee($conversation->public_code);
        }
    }
});

it('puts first who waits longest', function () {
    $answered = answeredConversation('1');
    $second = answeredConversation('2');
    ReplyDraft::factory()->create(['conversation_id' => $answered->id, 'based_on_inbound_id' => $answered->last_inbound_id, 'status' => DraftStatus::Sent]);
    personWrites($answered);
    personWrites($second);
    $this->actingAs(administrator());

    Livewire::test(Conversations::class)->assertSeeInOrder([$second->public_code, $answered->public_code]);
});

it('shows in a conversation only what left or may have left', function () {
    $conversation = answeredConversation();
    foreach (OutboundStatus::cases() as $status) {
        $draft = ReplyDraft::factory()->create(['conversation_id' => $conversation->id, 'status' => DraftStatus::Superseded]);
        OutboundMessage::factory()->create(['conversation_id' => $conversation->id, 'draft_id' => $draft->id, 'dedupe_key' => 'reply:'.$draft->id, 'body' => "Text {$status->value}.", 'status' => $status]);
    }
    $this->actingAs(administrator());
    $page = Livewire::test(ConversationPage::class, ['conversation' => $conversation->public_code]);

    foreach (OutboundStatus::cases() as $status) {
        in_array($status, [OutboundStatus::Pending, OutboundStatus::Canceled], true) ? $page->assertDontSee("Text {$status->value}.") : $page->assertSee("Text {$status->value}.");
    }
});

it('shows an account that was removed or has no contact', function () {
    $conversation = answeredConversation();
    TenGroupsAudience::$people['7']['contact'] = null;
    $this->actingAs(administrator());
    Livewire::test(ConversationPage::class, ['conversation' => $conversation->public_code])->assertSee('gives no address');
    $conversation->recipient->update(['subject_id' => null]);
    $conversation->inboundMessages()->update(['raw_text' => null, 'filtered_text' => null, 'status' => InboundStatus::Purged]);
    Livewire::test(ConversationPage::class, ['conversation' => $conversation->public_code])->assertSee('The account was deleted')->assertSee('Text erased.')->assertDontSee('Person asked to stop');
});

it('shows long lists in pages', function (Closure $fill, string $component, string $pageName, string $first, string $last) {
    $fill();
    $this->actingAs(administrator());

    Livewire::withQueryParams(['filter' => 'review'])->test($component)->assertSee($first)->assertDontSee($last)
        ->assertSeeHtml("nextPage('{$pageName}')")
        ->call('nextPage', $pageName)->assertSee($last)->assertDontSee($first);
})->with([
    'texts' => [fn () => collect(range(10, 30))->each(fn (int $number) => Template::factory()->create(['key' => "text_{$number}"])), Templates::class, 'page', 'text_10', 'text_30'],
    'tokens' => [fn () => collect(range(10, 20))->each(fn (int $number) => AccessToken::factory()->create(['name' => "Robot {$number}", 'expires_at' => now()->addDays($number)])), Overview::class, 'tokens', 'Robot 10', 'Robot 20'],
    'messages without a conversation' => [fn () => collect(range(10, 30))->each(fn (int $number) => InboundMessage::factory()->create(['conversation_id' => null, 'status' => InboundStatus::Unmatched, 'raw_text' => "Letter {$number}"])), Conversations::class, 'loose', 'Letter 30', 'Letter 10'],
]);

it('does not ask the database more as the lists grow', function (string $url) {
    $this->actingAs(administrator());
    $count = function () use ($url): int {
        cache()->flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();

        return count(DB::getQueryLog());
    };
    proposal(answeredConversation('1'));
    $one = $count();
    foreach (range(2, 6) as $subject) {
        proposal(answeredConversation((string) $subject));
    }

    expect($count())->toBe($one);
})->with(['/feedback/conversations', '/feedback/conversations?filter=review', '/feedback/approvals', '/feedback/templates']);

// Words.

it('has the same words in both languages', function () {
    expect(array_keys(words('pt_BR')))->toBe(array_keys(words('en')));

    foreach (words('en') as $key => $text) {
        preg_match_all('/(?<![\w:]):[a-z]+|\{\w+\}/', $text, $marks);
        preg_match_all('/(?<![\w:]):[a-z]+|\{\w+\}/', words('pt_BR')[$key], $translated);
        expect(Arr::sort($translated[0]))->toEqualCanonicalizing($marks[0], $key);
    }
});

it('has words for every state it can show', function (string $enum, string $prefix, array $except = []) {
    foreach ($enum::cases() as $case) {
        in_array($case, $except, true) || expect(words('en'))->toHaveKey($prefix.$case->value);
    }
})->with([
    [ConversationStatus::class, 'conversations.statuses.'],
    [ConversationFilter::class, 'conversations.filters.'],
    [ConversationFilter::class, 'conversations.filter_texts.'],
    [HoldReason::class, 'conversations.hold.'],
    [SuppressionReason::class, 'conversations.blocked.'],
    [OutboundStatus::class, 'conversations.outbound.', [OutboundStatus::Pending, OutboundStatus::Canceled]],
    [TokenScope::class, 'overview.scopes.'],
    [ActorType::class, 'approvals.authors.'],
]);

it('finds every word the panel asks for', function () {
    $files = [...glob(__DIR__.'/../../resources/views/{panel,layouts}/*.php', GLOB_BRACE), ...glob(__DIR__.'/../../src/{Livewire,Actions,Support}/*.php', GLOB_BRACE)];
    preg_match_all('/feedback::panel\.([a-z_.]+[a-z_])(?=[\'"])/', implode('', array_map(file_get_contents(...), $files)), $keys);

    expect(array_diff(array_unique($keys[1]), array_keys(words('en')), ['header', 'error', 'pagination', 'styles', 'odkey']))->toBe([])->and(count($keys[1]))->toBeGreaterThan(100);
});
