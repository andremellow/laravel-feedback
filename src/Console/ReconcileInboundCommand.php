<?php

namespace Andremellow\Feedback\Console;

use Andremellow\Feedback\Actions\ReconcileInbound;
use Andremellow\Feedback\Exceptions\MailGatewayUnavailable;
use Andremellow\Feedback\Support\SendingConfiguration;
use Illuminate\Console\Command;

class ReconcileInboundCommand extends Command
{
    protected $signature = 'feedback:reconcile-inbound {--days=3 : How far back to look, from 1 to 30}';

    protected $description = 'Look for received replies whose notice was lost';

    public function handle(ReconcileInbound $reconcile, SendingConfiguration $configuration): int
    {
        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 30]]);

        if ($days === false) {
            $this->error('Use --days with a number from 1 to 30.');

            return self::INVALID;
        }

        if (! $configuration->canReceive()) {
            $this->warn('Receiving is not configured yet.');

            return self::SUCCESS;
        }

        try {
            $reconcile->handle($days);
        } catch (MailGatewayUnavailable $exception) {
            report($exception);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
