<?php

namespace Andremellow\Feedback\Console;

use Andremellow\Feedback\Models\AccessToken;
use Andremellow\Feedback\Services\AccessTokenService;
use Illuminate\Console\Command;

class ListTokensCommand extends Command
{
    protected $signature = 'feedback:token-list';

    protected $description = 'List the access tokens, without their secret';

    public function handle(AccessTokenService $tokens): int
    {
        $this->table(['Id', 'Name', 'Scope', 'Owner', 'State', 'Expires', 'Last used'], $tokens->all()->map(fn (AccessToken $token): array => [
            $token->id,
            $token->name,
            $token->scope->value,
            $token->admin_id,
            match (true) {
                $token->revoked_at !== null => 'revoked',
                $token->isUsable() => 'valid',
                default => 'expired',
            },
            $token->expires_at->toDateString(),
            $token->last_used_at?->toDateTimeString() ?? 'never',
        ])->all());

        return self::SUCCESS;
    }
}
