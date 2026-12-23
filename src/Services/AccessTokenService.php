<?php

namespace Andremellow\Feedback\Services;

use Andremellow\Feedback\Enums\TokenScope;
use Andremellow\Feedback\Models\AccessToken;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Collection;

final readonly class AccessTokenService
{
    private const int PER_PAGE = 10;

    public function create(string $name, TokenScope $scope, string $adminId, string $tokenHash, CarbonImmutable $expiresAt): AccessToken
    {
        return AccessToken::query()->create([
            'name' => $name,
            'scope' => $scope,
            'admin_id' => $adminId,
            'token_hash' => $tokenHash,
            'expires_at' => $expiresAt,
        ]);
    }

    public function findByHash(string $tokenHash): ?AccessToken
    {
        return AccessToken::query()->where('token_hash', $tokenHash)->first();
    }

    /** Answers false when there is no such token or it was already revoked. */
    public function revoke(string $id, CarbonImmutable $now): bool
    {
        return AccessToken::query()->whereKey($id)->whereNull('revoked_at')->update(['revoked_at' => $now]) === 1;
    }

    /** Once a minute is enough to see that a token is in use. */
    public function markUsed(AccessToken $token, CarbonImmutable $now): void
    {
        if ($token->last_used_at === null || $token->last_used_at->lt($now->subMinute())) {
            AccessToken::query()->whereKey($token->id)->update(['last_used_at' => $now]);
        }
    }

    /** @return Paginator<int, AccessToken> In use, or expired not long ago, so that nobody wonders why the assistant stopped. */
    public function forPanel(CarbonImmutable $now): Paginator
    {
        return AccessToken::query()->whereNull('revoked_at')->where('expires_at', '>', $now->subDays(30))->orderBy('expires_at')->orderBy('id')->simplePaginate(self::PER_PAGE, pageName: 'tokens');
    }

    /** @return Collection<int, AccessToken> Whole, for the terminal: a token lost on another page would not be revoked. */
    public function all(): Collection
    {
        return AccessToken::query()->orderByDesc('created_at')->orderByDesc('id')->get();
    }
}
