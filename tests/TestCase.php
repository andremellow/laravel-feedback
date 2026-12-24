<?php

namespace Andremellow\Feedback\Tests;

use Andremellow\Feedback\FeedbackServiceProvider;
use Andremellow\Feedback\Tests\Fixtures\OfficeOnly;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Server\McpServiceProvider;
use Livewire\LivewireServiceProvider;
use Odkey\Laravel\OdkeyServiceProvider;
use Orchestra\Testbench\TestCase as Testbench;
use Workbench\App\Audience\TenGroupsAudience;
use Workbench\App\Models\User;

abstract class TestCase extends Testbench
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Nothing in this suite may reach the network.
        Http::preventStrayRequests();
        TenGroupsAudience::reset();
        OfficeOnly::$away = false;
    }

    /**
     * @param  Application  $app
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [LivewireServiceProvider::class, McpServiceProvider::class, OdkeyServiceProvider::class, FeedbackServiceProvider::class];
    }

    /** @param  Application  $app */
    protected function defineEnvironment($app): void
    {
        $app['config']->set([
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'app.timezone' => 'UTC',
            'auth.providers.users.model' => User::class,
            'database.default' => 'testing',
            'database.connections.testing' => self::connection(),
            'feedback.audience_provider' => TenGroupsAudience::class,
            'feedback.admin_gate' => 'administer',
            'feedback.panel.middleware' => ['web', 'auth:web', 'office:panel'],
            'feedback.hash_key' => str_repeat('h', 32),
            'feedback.unsubscribe_key' => str_repeat('u', 32),
            'feedback.from' => 'Ana from Example <hello@reply.example.test>',
            'feedback.reply_domain' => 'reply.example.test',
            'feedback.resend.send_key' => 're_send_test',
            'feedback.resend.read_key' => 're_read_test',
            'feedback.resend.webhook_secret' => 'whsec_'.base64_encode(str_repeat('s', 24)),
        ]);

        $app->make('router')->aliasMiddleware('office', OfficeOnly::class);
        $app->afterResolving('migrator', fn (Migrator $migrator) => $migrator->path(__DIR__.'/../workbench/database/migrations'));

        Gate::define('administer', fn (User $user): bool => $user->is_admin);
    }

    /** @return array<string, mixed> */
    private static function connection(): array
    {
        if (env('FEEDBACK_TEST_CONNECTION') !== 'pgsql') {
            return ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true];
        }

        // A throwaway database: the suite drops every table in it.
        return [
            'driver' => 'pgsql',
            'host' => env('FEEDBACK_TEST_PG_HOST', '127.0.0.1'),
            'port' => env('FEEDBACK_TEST_PG_PORT', '54329'),
            'database' => env('FEEDBACK_TEST_PG_DATABASE', 'feedback_test'),
            'username' => env('FEEDBACK_TEST_PG_USERNAME', 'feedback'),
            'password' => env('FEEDBACK_TEST_PG_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'search_path' => 'public',
            'sslmode' => 'prefer',
        ];
    }
}
