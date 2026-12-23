<?php

namespace Andremellow\Feedback\Support;

use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Throwable;

/** Puts jobs in the queue the app chose, only after the current transaction is saved. */
final readonly class FeedbackQueue
{
    public function __construct(private Dispatcher $bus, private Config $config, private Cache $cache) {}

    public function push(ShouldQueue $job): void
    {
        $lock = $job instanceof ShouldBeUnique ? new UniqueLock($this->cache) : null;

        // Laravel only checks this in the dispatch() helper, which the package does not use.
        if ($lock?->acquire($job) === false) {
            return;
        }

        try {
            $this->bus->dispatch(
                $job->onConnection($this->config->get('feedback.queue.connection'))
                    ->onQueue($this->config->get('feedback.queue.name'))
                    ->afterCommit(),
            );
        } catch (Throwable $exception) {
            // Nothing was queued, so the next attempt must not be taken for a repeated one.
            $lock?->release($job);

            throw $exception;
        }
    }
}
