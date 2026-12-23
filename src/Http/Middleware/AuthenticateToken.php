<?php

namespace Andremellow\Feedback\Http\Middleware;

use Andremellow\Feedback\Enums\ToolError;
use Andremellow\Feedback\Models\AccessToken;
use Andremellow\Feedback\Services\AccessTokenService;
use Andremellow\Feedback\Support\Administrators;
use Andremellow\Feedback\Support\Fingerprint;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Lets in only a valid token whose owner still administers the app, checked on every call. */
final readonly class AuthenticateToken
{
    public const string GUARD = 'feedback-token';

    private const int FAILURES_PER_MINUTE = 20;

    public function __construct(
        private AccessTokenService $tokens,
        private Administrators $administrators,
        private Fingerprint $fingerprint,
        private RateLimiter $limiter,
        private Auth $auth,
        private Config $config,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $token = $this->authenticate((string) $request->bearerToken());
        } catch (Throwable $exception) {
            report($exception);

            return new JsonResponse(['error' => ToolError::Unavailable->value], 503);
        }

        if ($token === null) {
            return $this->refuse($request);
        }

        $key = 'feedback-mcp|'.$token->id;

        if (! $this->limiter->attempt($key, max(1, (int) $this->config->get('feedback.mcp.per_minute')), fn (): bool => true)) {
            return $this->tooMany($key);
        }

        $previous = $this->auth->getDefaultDriver();
        $this->auth->guard(self::GUARD)->setUser($token);
        $this->auth->shouldUse(self::GUARD);

        try {
            return $next($request);
        } finally {
            // The process may serve another request after this one.
            $this->auth->guard(self::GUARD)->forgetUser();
            $this->auth->shouldUse($previous);
        }
    }

    private function authenticate(#[SensitiveParameter] string $bearer): ?AccessToken
    {
        if (preg_match('/\Afbk_[A-Za-z0-9]{48}\z/', $bearer) !== 1) {
            return null;
        }

        $token = $this->tokens->findByHash($this->fingerprint->token($bearer));

        if ($token === null || ! $token->isUsable() || $this->administrators->find($token->admin_id) === null) {
            return null;
        }

        $this->tokens->markUsed($token, CarbonImmutable::now());

        return $token;
    }

    /** Only failures count for the address, so a stranger cannot lock out a valid token. */
    private function refuse(Request $request): JsonResponse
    {
        $key = 'feedback-mcp-refused|'.$request->ip();

        return $this->limiter->attempt($key, self::FAILURES_PER_MINUTE, fn (): bool => true)
            ? new JsonResponse(['error' => 'unauthenticated'], 401, ['WWW-Authenticate' => 'Bearer realm="feedback"'])
            : $this->tooMany($key);
    }

    private function tooMany(string $key): JsonResponse
    {
        return new JsonResponse(['error' => ToolError::LimitReached->value], 429, ['Retry-After' => (string) $this->limiter->availableIn($key)]);
    }
}
