<?php

namespace Andremellow\Feedback\Tests;

use Closure;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Real processes with real commits: a transaction around the test would hide every race.
 */
abstract class RaceTestCase extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('Needs the pcntl extension.');
        }

        $this->folder = sys_get_temp_dir().'/feedback-race-'.bin2hex(random_bytes(6));
        mkdir($this->folder);
        touch($this->folder.'/database.sqlite');

        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        // The rows were committed, so the next test has to start from new tables.
        RefreshDatabaseState::$migrated = false;
        array_map(unlink(...), glob($this->folder.'/*') ?: []);
        rmdir($this->folder);
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        if ($app['config']->get('database.connections.testing.driver') === 'sqlite') {
            $app['config']->set('database.default', 'race');
            $app['config']->set('database.connections.race', [
                'driver' => 'sqlite', 'database' => $this->folder.'/database.sqlite', 'prefix' => '',
                'foreign_key_constraints' => true, 'busy_timeout' => 10000, 'journal_mode' => 'wal', 'transaction_mode' => 'IMMEDIATE',
            ]);
        }
    }

    public function refreshDatabase(): void
    {
        $this->artisan('migrate:fresh')->run();
    }

    /**
     * Runs the work in several processes at the same moment and returns what each one answered.
     *
     * @param  Closure(int): mixed  $work
     * @return list<mixed>
     */
    protected function race(int $workers, Closure $work): array
    {
        DB::disconnect();
        $start = microtime(true) + 0.15;
        $children = [];

        for ($worker = 0; $worker < $workers; $worker++) {
            $pid = pcntl_fork();

            if ($pid === -1) {
                throw new RuntimeException('Could not start a process.');
            }

            if ($pid === 0) {
                $this->work($worker, $start, $work);
            }

            $children[] = $pid;
        }

        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
        }

        return array_map(function (int $worker): mixed {
            $answer = json_decode((string) @file_get_contents("{$this->folder}/{$worker}.json"), true);

            return isset($answer['error']) || $answer === null
                ? throw new RuntimeException('A process failed: '.($answer['error'] ?? 'no answer'))
                : $answer['value'];
        }, range(0, $workers - 1));
    }

    private function work(int $worker, float $start, Closure $work): never
    {
        try {
            DB::connection()->getPdo();
            usleep((int) max(0, ($start - microtime(true)) * 1_000_000));
            $answer = ['value' => $work($worker)];
        } catch (Throwable $exception) {
            $answer = ['error' => $exception::class.': '.$exception->getMessage()];
        }

        file_put_contents("{$this->folder}/{$worker}.json", json_encode($answer));

        // Ends without the shutdown code of the test runner, which belongs to the parent.
        posix_kill(getmypid(), SIGKILL);
        exit;
    }
}
