<?php

namespace Andremellow\Feedback\Console;

use Andremellow\Feedback\Actions\IssueToken;
use Andremellow\Feedback\Enums\TokenScope;
use Illuminate\Console\Command;
use InvalidArgumentException;

class IssueTokenCommand extends Command
{
    protected $signature = 'feedback:token-issue {scope : routine or support} {--admin= : Id of the administrator who owns it} {--name=Assistant : A name to recognise it by}';

    protected $description = 'Create an access token for an assistant and show it once';

    public function handle(IssueToken $issue): int
    {
        $scope = TokenScope::tryFrom((string) $this->argument('scope'));
        $admin = (string) $this->option('admin');
        $name = trim((string) $this->option('name'));

        if ($scope === null || $admin === '' || $name === '' || mb_strlen($name) > 100) {
            $this->components->error('Use a scope (routine or support), --admin with an account id and a --name with up to 100 characters.');

            return self::INVALID;
        }

        try {
            $token = $issue->handle($scope, $admin, $name);
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Token {$token->id}, valid until {$token->expiresAt->toDateString()}. It is shown only now:");
        $this->line($token->plainText);
        $this->components->warn('Never give a routine token and a support token to the same assistant.');

        return self::SUCCESS;
    }
}
