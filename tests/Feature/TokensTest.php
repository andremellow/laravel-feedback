<?php

use Andremellow\Feedback\Actions\IssueToken;
use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\TokenScope;
use Andremellow\Feedback\Models\AccessToken;
use Andremellow\Feedback\Models\AuditEvent;
use Andremellow\Feedback\Services\AccessTokenService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Workbench\App\Models\User;

it('shows a new token once and keeps only its fingerprint', function () {
    $this->travelTo('2026-12-22 15:00:00');
    $admin = administrator();

    expect(Artisan::call('feedback:token-issue', ['scope' => 'support', '--admin' => (string) $admin->id, '--name' => 'Reader']))->toBe(0);
    preg_match('/fbk_[A-Za-z0-9]{48}/', Artisan::output(), $plain);
    $token = AccessToken::query()->sole();

    expect($token->scope)->toBe(TokenScope::Support)
        ->and($token->name)->toBe('Reader')
        ->and($token->expires_at->toDateString())->toBe('2027-01-21')
        ->and(json_encode($token->getAttributes()))->not->toContain(substr($plain[0], 4))
        ->and(AuditEvent::query()->sole()->action)->toBe(AuditAction::TokenIssued)
        ->and(mcp($plain[0], 'tools/list')->status())->toBe(200);
});

it('issues a token only to an administrator and with a known scope', function (array $arguments) {
    User::factory()->create(['id' => 50]);

    expect(Artisan::call('feedback:token-issue', $arguments))->not->toBe(0)->and(AccessToken::query()->count())->toBe(0);
})->with([
    'ordinary person' => [['scope' => 'routine', '--admin' => '50']],
    'nobody' => [['scope' => 'routine', '--admin' => '999']],
    'no owner' => [['scope' => 'routine']],
    'unknown scope' => [['scope' => 'everything', '--admin' => '50']],
]);

it('keeps the validity between 1 and 90 days', function (mixed $days, int $expected) {
    $this->travelTo('2026-12-22 15:00:00');
    config(['feedback.token_days' => $days]);

    expect((int) now()->diffInDays(app(IssueToken::class)->handle(TokenScope::Routine, (string) administrator()->id, 'A')->expiresAt))->toBe($expected);
})->with([[0, 1], [-5, 1], [7, 7], [9999, 90]]);

it('lists tokens without anything that opens the door', function () {
    $plain = bearer(TokenScope::Routine);
    Artisan::call('feedback:token-list');
    $output = Artisan::output();

    expect($output)->toContain(strtolower(AccessToken::query()->sole()->id))->toContain('valid')
        ->and($output)->not->toContain($plain)
        ->and($output)->not->toContain(AccessToken::query()->sole()->token_hash);
});

it('lists every token in the terminal, so that none is missed when one must be revoked', function () {
    $tokens = AccessToken::factory()->count(25)->create();
    Artisan::call('feedback:token-list');

    expect(Artisan::output())->toContain(...$tokens->map(fn (AccessToken $token): string => strtolower($token->id)));
});

it('refuses a revoked token in the next call', function () {
    $plain = bearer(TokenScope::Routine);
    $id = AccessToken::query()->sole()->id;
    mcp($plain, 'tools/list')->assertOk();

    $this->artisan('feedback:token-revoke', ['id' => $id])->assertSuccessful();
    mcp($plain, 'tools/list')->assertUnauthorized();
    $this->artisan('feedback:token-revoke', ['id' => $id])->assertFailed();
});

it('refuses an expired token and one whose owner no longer administers', function () {
    $admin = administrator();
    $plain = bearer(TokenScope::Support, $admin);

    $admin->update(['is_admin' => false]);
    mcp($plain, 'tools/list')->assertUnauthorized();

    $admin->update(['is_admin' => true]);
    mcp($plain, 'tools/list')->assertOk();

    $this->travel(31)->days();
    mcp($plain, 'tools/list')->assertUnauthorized();
});

it('answers every bad token the same way', function (?string $token) {
    mcp($token, 'tools/list')
        ->assertUnauthorized()
        ->assertExactJson(['error' => 'unauthenticated'])
        ->assertHeader('WWW-Authenticate', 'Bearer realm="feedback"');
})->with(['none' => null, 'empty' => '', 'other shape' => 'abc', 'unknown' => 'fbk_'.str_repeat('a', 48), 'line break' => 'fbk_'.str_repeat('a', 48)."\n"]);

it('takes no token from the address or the body', function () {
    $plain = bearer(TokenScope::Routine);

    $this->postJson("/feedback/mcp?token={$plain}&access_token={$plain}", ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'token' => $plain])->assertUnauthorized();
});

it('does not accept an administrator session as a token', function () {
    $this->actingAs(administrator());

    mcp(null, 'tools/list')->assertUnauthorized();
});

it('never opens another route with a token, nor leaves it signed in', function () {
    Route::middleware('auth:web')->get('/app-only', fn () => 'inside');
    $plain = bearer(TokenScope::Routine);
    mcp($plain, 'tools/list')->assertOk();

    expect(auth()->getDefaultDriver())->toBe('web')->and(auth()->user())->toBeNull();
    $this->getJson('/app-only', ['Authorization' => 'Bearer '.$plain])->assertUnauthorized();
});

it('limits the calls of each token on its own', function () {
    config(['feedback.mcp.per_minute' => 3]);
    [$first, $second] = [bearer(TokenScope::Routine), bearer(TokenScope::Support)];

    foreach (range(1, 3) as $ignored) {
        mcp($first, 'tools/list')->assertOk();
    }

    mcp($first, 'tools/list')->assertTooManyRequests()->assertExactJson(['error' => 'limit_reached'])->assertHeader('Retry-After');
    mcp($second, 'tools/list')->assertOk();
    $this->travel(61)->seconds();
    mcp($first, 'tools/list')->assertOk();
});

it('slows down guessing without locking out a valid token', function () {
    $plain = bearer(TokenScope::Routine);

    foreach (range(1, 20) as $ignored) {
        mcp('fbk_'.str_repeat('a', 48), 'tools/list')->assertUnauthorized();
    }

    mcp('fbk_'.str_repeat('a', 48), 'tools/list')->assertTooManyRequests();
    mcp($plain, 'tools/list')->assertOk();
});

it('writes when a token was used at most once a minute', function () {
    $this->travelTo('2026-12-22 15:00:00');
    $plain = bearer(TokenScope::Routine);
    mcp($plain, 'tools/list');
    $this->travel(30)->seconds();
    mcp($plain, 'tools/list');
    expect(AccessToken::query()->sole()->last_used_at->toTimeString())->toBe('15:00:00');

    $this->travel(31)->seconds();
    mcp($plain, 'tools/list');
    expect(AccessToken::query()->sole()->last_used_at->toTimeString())->toBe('15:01:01');
});

it('closes the door when the check itself fails', function () {
    $plain = bearer(TokenScope::Routine);
    config(['app.debug' => true, 'feedback.hash_key' => null]);

    mcp($plain, 'tools/list')->assertStatus(503)->assertExactJson(['error' => 'unavailable']);
    expect(app(AccessTokenService::class)->all())->toHaveCount(1);
});
