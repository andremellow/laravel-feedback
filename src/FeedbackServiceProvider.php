<?php

namespace Andremellow\Feedback;

use Andremellow\Feedback\Console\IssueTokenCommand;
use Andremellow\Feedback\Console\ListTokensCommand;
use Andremellow\Feedback\Console\PurgeCommand;
use Andremellow\Feedback\Console\ReconcileInboundCommand;
use Andremellow\Feedback\Console\ReviewStuckCommand;
use Andremellow\Feedback\Console\RevokeTokenCommand;
use Andremellow\Feedback\Contracts\AudienceProvider;
use Andremellow\Feedback\Contracts\MailGateway;
use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Events\DeliveryInterrupted;
use Andremellow\Feedback\Events\FetchInterrupted;
use Andremellow\Feedback\Exceptions\MissingConfiguration;
use Andremellow\Feedback\Gateways\ResendMailGateway;
use Andremellow\Feedback\Http\Middleware\AuthenticateToken;
use Andremellow\Feedback\Listeners\AbandonInterruptedFetch;
use Andremellow\Feedback\Listeners\CountAppMail;
use Andremellow\Feedback\Listeners\FlagInterruptedDelivery;
use Andremellow\Feedback\Livewire\Approvals;
use Andremellow\Feedback\Livewire\ConversationPage;
use Andremellow\Feedback\Livewire\Conversations;
use Andremellow\Feedback\Livewire\Overview;
use Andremellow\Feedback\Livewire\Security;
use Andremellow\Feedback\Livewire\TemplateEditor;
use Andremellow\Feedback\Livewire\Templates;
use Andremellow\Feedback\Models\AccessToken;
use Andremellow\Feedback\Support\FeedbackAccess;
use Andremellow\Feedback\Support\PanelStyles;
use Andremellow\Feedback\Support\UnsubscribeLink;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Routing\Router;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Livewire\Livewire;

class FeedbackServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/feedback.php', 'feedback');

        $this->app->bind(MailGateway::class, ResendMailGateway::class);

        // Here and not in boot(): the answer of the package comes before any Gate::before of the app,
        // so a "super admin" shortcut can never give an ability to a token.
        $this->callAfterResolving(GateContract::class, function (GateContract $gate): void {
            $gate->before(fn (?Authenticatable $user, string $ability): ?bool => match ($known = FeedbackAbility::tryFrom($ability)) {
                null => $user instanceof AccessToken ? false : null,
                default => $user !== null && $this->app->make(FeedbackAccess::class)->allows($user, $known),
            });
        });

        $this->app->bind(AudienceProvider::class, function (Application $app): AudienceProvider {
            $class = $app->make('config')->get('feedback.audience_provider');

            if (! is_string($class) || ! is_a($class, AudienceProvider::class, true)) {
                throw MissingConfiguration::for('audience_provider', 'a class that implements '.AudienceProvider::class);
            }

            return $app->make($class);
        });
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        $this->loadTranslationsFrom(__DIR__.'/../lang', 'feedback');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'feedback');
        View::composer('feedback::panel.styles', function ($view): void {
            $view->with('sheets', $this->app->make(PanelStyles::class)->sheets());
        });
        // The assistant has a guard of its own, so a token never becomes the person of a session.
        $this->app->make('config')->set('auth.guards.'.AuthenticateToken::GUARD, ['driver' => AuthenticateToken::GUARD]);
        Auth::viaRequest(AuthenticateToken::GUARD, fn (): null => null);

        $this->loadRoutesFrom(__DIR__.'/../routes/feedback.php');

        RateLimiter::for('feedback-unsubscribe', function (Request $request): array {
            $code = (string) $request->route('recipient');

            return [
                Limit::perMinute(60)->by('feedback-unsubscribe|'.$request->ip()),
                // Only a valid link counts for the person, so a stranger cannot use up their attempts.
                ...($this->app->make(UnsubscribeLink::class)->isValid($code, $request->query('signature')) ? [Limit::perMinute(10)->by('feedback-unsubscribe|'.$code)] : []),
            ];
        });

        $this->registerPanel();

        Event::listen(MessageSent::class, CountAppMail::class);
        Event::listen(DeliveryInterrupted::class, FlagInterruptedDelivery::class);
        Event::listen(FetchInterrupted::class, AbandonInterruptedFetch::class);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $config = $this->app->make('config');

            if (! $config->get('feedback.schedule.enabled')) {
                return;
            }

            $minutes = min(60, max(5, (int) $config->get('feedback.reconcile_minutes')));

            $schedule->command(ReviewStuckCommand::class)->everyFiveMinutes()->onOneServer()->withoutOverlapping(10);
            $schedule->command(ReconcileInboundCommand::class)->cron($minutes === 60 ? '0 * * * *' : "*/{$minutes} * * * *")->onOneServer()->withoutOverlapping(30);
            $schedule->command(PurgeCommand::class)->dailyAt('04:10')->onOneServer()->withoutOverlapping(60);
        });

        if ($this->app->runningInConsole()) {
            $this->commands([ReviewStuckCommand::class, ReconcileInboundCommand::class, PurgeCommand::class, IssueTokenCommand::class, RevokeTokenCommand::class, ListTokensCommand::class]);
            $this->publishes([__DIR__.'/../config/feedback.php' => config_path('feedback.php')], 'feedback-config');
        }
    }

    private function registerPanel(): void
    {
        if (! config('feedback.panel.enabled')) {
            return;
        }

        foreach (['overview' => Overview::class, 'templates' => Templates::class, 'template-editor' => TemplateEditor::class, 'approvals' => Approvals::class, 'conversations' => Conversations::class, 'conversation' => ConversationPage::class, 'security' => Security::class] as $name => $component) {
            Livewire::component("feedback.{$name}", $component);
        }

        // Livewire repeats only the middleware it knows on its own requests, so the ones the app chose
        // for the panel are added. After every provider, when the names of the app are known.
        $this->app->booted(function (): void {
            $router = $this->app->make(Router::class);
            $chosen = array_filter($router->resolveMiddleware(Arr::wrap(config('feedback.panel.middleware')), ['web']), is_string(...));

            Livewire::addPersistentMiddleware(array_values(array_map(fn (string $middleware): string => Str::before($middleware, ':'), $chosen)));
        });
    }
}
