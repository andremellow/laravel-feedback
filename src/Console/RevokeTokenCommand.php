<?php

namespace Andremellow\Feedback\Console;

use Andremellow\Feedback\Actions\RevokeToken;
use Illuminate\Console\Command;

class RevokeTokenCommand extends Command
{
    protected $signature = 'feedback:token-revoke {id : Id shown by feedback:token-list}';

    protected $description = 'Stop accepting an access token at once';

    public function handle(RevokeToken $revoke): int
    {
        if (! $revoke->handle((string) $this->argument('id'))) {
            $this->components->error('There is no such token, or it was already revoked.');

            return self::FAILURE;
        }

        $this->components->info('Token revoked.');

        return self::SUCCESS;
    }
}
