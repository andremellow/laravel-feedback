<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Data\IssuedToken;
use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\TokenScope;
use Andremellow\Feedback\Services\AccessTokenService;
use Andremellow\Feedback\Services\AuditService;
use Andremellow\Feedback\Support\Administrators;
use Andremellow\Feedback\Support\Fingerprint;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Creates a token of one scope for a current administrator. Only its fingerprint is kept. */
final readonly class IssueToken
{
    public const string PREFIX = 'fbk_';

    private const int MAX_DAYS = 90;

    public function __construct(
        private AccessTokenService $tokens,
        private Administrators $administrators,
        private Fingerprint $fingerprint,
        private AuditService $audit,
        private Config $config,
    ) {}

    public function handle(TokenScope $scope, string $adminId, string $name): IssuedToken
    {
        if ($this->administrators->find($adminId) === null) {
            throw new InvalidArgumentException('This account does not administer the app.');
        }

        $plainText = self::PREFIX.Str::random(48);
        $expiresAt = CarbonImmutable::now()->addDays(min(self::MAX_DAYS, max(1, (int) $this->config->get('feedback.token_days'))));

        $token = DB::transaction(function () use ($scope, $adminId, $name, $plainText, $expiresAt) {
            $token = $this->tokens->create($name, $scope, $adminId, $this->fingerprint->token($plainText), $expiresAt);
            $this->audit->record(AuditAction::TokenIssued, $token->id, ['scope' => $scope->value]);

            return $token;
        }, attempts: 3);

        return new IssuedToken($token->id, $plainText, $expiresAt);
    }
}
