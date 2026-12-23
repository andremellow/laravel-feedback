<?php

namespace Andremellow\Feedback\Console;

use Andremellow\Feedback\Actions\ReviewStuckMessages;
use Illuminate\Console\Command;

class ReviewStuckCommand extends Command
{
    protected $signature = 'feedback:review-stuck';

    protected $description = 'Send interrupted messages to review and queue forgotten ones again';

    public function handle(ReviewStuckMessages $review): int
    {
        $review->handle();

        return self::SUCCESS;
    }
}
