<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Services\AccessTokenService;
use Andremellow\Feedback\Services\AuditService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The next call with this token is refused. */
final readonly class RevokeToken
{
    public function __construct(private AccessTokenService $tokens, private AuditService $audit) {}

    /** Answers false when there is no such token or it was already revoked. */
    public function handle(string $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $revoked = $this->tokens->revoke($id, CarbonImmutable::now());

            if ($revoked) {
                $this->audit->record(AuditAction::TokenRevoked, $id);
            }

            return $revoked;
        }, attempts: 3);
    }
}
