<?php

use Andremellow\Feedback\Http\Controllers\MailWebhookController;
use Andremellow\Feedback\Http\Controllers\PanelStylesheetController;
use Andremellow\Feedback\Http\Controllers\UnsubscribeController;
use Andremellow\Feedback\Http\Middleware\AuthenticateToken;
use Andremellow\Feedback\Http\Middleware\ProtectPanel;
use Andremellow\Feedback\Livewire\Approvals;
use Andremellow\Feedback\Livewire\ConversationPage;
use Andremellow\Feedback\Livewire\Conversations;
use Andremellow\Feedback\Livewire\Overview;
use Andremellow\Feedback\Livewire\Security;
use Andremellow\Feedback\Livewire\TemplateEditor;
use Andremellow\Feedback\Livewire\Templates;
use Andremellow\Feedback\Mcp\FeedbackServer;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server\Middleware\AddWwwAuthenticateHeader;

// The signature of the provider is the only proof, and it is checked over the raw body.
Route::post(trim((string) config('feedback.webhook.path'), '/'), MailWebhookController::class)->name('feedback.webhook');

// Outside the "web" group on purpose: mail providers send no session and no CSRF token.
Route::middleware('throttle:feedback-unsubscribe')->group(function (): void {
    $path = trim((string) config('feedback.unsubscribe.path'), '/').'/{recipient}';

    Route::get($path, [UnsubscribeController::class, 'show'])->name('feedback.unsubscribe');
    Route::post($path, [UnsubscribeController::class, 'store'])->name('feedback.unsubscribe.store');
});

if (config('feedback.mcp.enabled')) {
    // The token is checked before anything reads the message.
    Route::middleware(AuthenticateToken::class)->group(function (): void {
        Mcp::web(trim((string) config('feedback.mcp.path'), '/'), FeedbackServer::class)
            ->withoutMiddleware(AddWwwAuthenticateHeader::class)
            ->name('feedback.mcp');
    });
}

if (config('feedback.panel.enabled')) {
    Route::get('feedback/assets/panel.css', PanelStylesheetController::class)->name('feedback.assets.panel');

    Route::middleware([...Arr::wrap(config('feedback.panel.middleware')), ProtectPanel::class])
        ->prefix(trim((string) config('feedback.panel.prefix'), '/'))
        ->name('feedback.panel.')
        ->group(function (): void {
            Route::livewire('/', Overview::class)->name('overview');
            Route::livewire('/templates', Templates::class)->name('templates');
            Route::livewire('/templates/new', TemplateEditor::class)->name('templates.new');
            Route::livewire('/templates/{template}', TemplateEditor::class)->whereNumber('template')->name('template');
            Route::livewire('/approvals', Approvals::class)->name('approvals');
            Route::livewire('/conversations', Conversations::class)->name('conversations');
            Route::livewire('/conversations/{conversation}', ConversationPage::class)->whereUlid('conversation')->name('conversation');

            if (config('feedback.odkey.enabled') && config('feedback.odkey.pairing_ui')) {
                Route::livewire('/security', Security::class)->name('security');
            }
        });
}
