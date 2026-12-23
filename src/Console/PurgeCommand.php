<?php

namespace Andremellow\Feedback\Console;

use Andremellow\Feedback\Actions\PurgeContent;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as Config;

class PurgeCommand extends Command
{
    protected $signature = 'feedback:purge';

    protected $description = 'Erase the texts that are older than allowed';

    public function handle(PurgeContent $purge, Config $config): int
    {
        $purge->handle((int) $config->get('feedback.retention.raw_days'), (int) $config->get('feedback.retention.content_days'));

        return self::SUCCESS;
    }
}
