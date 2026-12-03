<?php

declare(strict_types=1);

namespace Tests\Support;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Event\Code\Test;
use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;

/** Optional, payload-free progress for long PHPUnit runs. */
final class TestExtension implements Extension
{
    /** @var resource|null */
    private $stream = null;

    /** @var array<string,string> */
    private array $statuses = [];

    /** @var array<string,Test> */
    private array $active = [];

    /** @var array<string,true> */
    private array $completed = [];

    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        $basename = getenv('CRM_TEST_PROGRESS_LOG');
        if ($basename === false || $basename === '') {
            return;
        }
        if (preg_match('/\\A[A-Za-z0-9][A-Za-z0-9._-]{0,110}\\.jsonl\\z/D', $basename) !== 1
            || str_contains($basename, '..')
            || preg_match('/\\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\\.|$)/i', $basename) === 1) {
            $this->abort('CRM_TEST_PROGRESS_LOG must be a safe .jsonl basename in backend/storage/logs.');
        }
        $directory = realpath(dirname(__DIR__, 2).'/storage/logs');
        if ($directory === false || ! is_dir($directory) || ! is_writable($directory)) {
            $this->abort('The progress log directory is missing or not writable.');
        }
        $path = $directory.DIRECTORY_SEPARATOR.$basename;
        if (is_link($path) || (file_exists($path) && (! is_file($path) || dirname((string) realpath($path)) !== $directory))) {
            $this->abort('The progress log must be a regular file within backend/storage/logs.');
        }
        $stream = @fopen($path, 'ab');
        if ($stream === false) {
            $this->abort('Cannot open the requested progress log for append.');
        }
        $this->stream = $stream;
        if (! @flock($stream, LOCK_EX)) {
            $this->abort('Cannot lock the requested progress log.');
        }
        if (! @fflush($stream)) {
            $this->abort('Cannot flush the requested progress log.');
        }
        @flock($stream, LOCK_UN);
        TestProgressLifecycleSubscribers::register($facade, $this);
        TestProgressOutcomeSubscribers::register($facade, $this);
    }

    public function started(Test $test): void
    {
        // PHPUnit omits Finished when preparation never completed. By the next
        // start all teardown/outcome events for that previous test are final.
        $this->flushActive();
        unset($this->completed[$test->id()]);
        $this->active[$test->id()] = $test;
        $this->statuses[$test->id()] = 'RUNNING';
        $this->write('test.started', $this->id($test), 'RUNNING');
    }

    public function outcome(Test $test, string $status): void
    {
        if (isset($this->completed[$test->id()])) {
            return;
        }
        if (! isset($this->active[$test->id()])) {
            $this->active[$test->id()] = $test;
            $this->statuses[$test->id()] = 'RUNNING';
            $this->write('test.started', $this->id($test), 'RUNNING');
        }
        $rank = ['RUNNING' => 0, 'PASSED' => 1, 'SKIPPED' => 2, 'INCOMPLETE' => 3, 'RISKY' => 4, 'FAILED' => 5, 'ERRORED' => 6];
        if (($rank[$status] ?? -1) >= ($rank[$this->statuses[$test->id()] ?? 'RUNNING'] ?? 0)) {
            $this->statuses[$test->id()] = $status;
        }
    }

    public function finished(Test $test): void
    {
        if (isset($this->completed[$test->id()])) {
            return;
        }
        $status = $this->statuses[$test->id()] ?? 'UNKNOWN';
        $this->write('test.finished', $this->id($test), $status === 'RUNNING' ? 'UNKNOWN' : $status);
        unset($this->statuses[$test->id()],$this->active[$test->id()]);
        $this->completed[$test->id()] = true;
    }

    public function preparationFailed(Test $test, string $status): void
    {
        $this->outcome($test, $status);
    }

    public function run(string $event, string $status): void
    {
        if ($event === 'run.finished') {
            $this->flushActive();
        }
        $this->write($event, null, $status);
    }

    private function flushActive(): void
    {
        foreach ($this->active as $test) {
            $this->finished($test);
        }
    }

    private function id(Test $test): string
    {
        if ($test instanceof TestMethod) {
            $base = $test->className().'::'.$test->methodName();

            // Dataset names can contain arbitrary input. Preserve identity without
            // logging those names, test arguments, descriptions or exception text.
            return $test->id() === $base ? $base : $base.'#'.substr(hash('sha256', $test->id()), 0, 16);
        }

        return 'test#'.substr(hash('sha256', $test->id()), 0, 16);
    }

    private function write(string $event, ?string $testId, string $status): void
    {
        if ($this->stream === null) {
            return;
        }
        $line = json_encode(['pid' => getmypid(), 'at_utc' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z'),
            'event' => $event, 'test_id' => $testId, 'status' => $status], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).PHP_EOL;
        if (! @flock($this->stream, LOCK_EX)) {
            $this->abort('Cannot lock the progress log while recording an event.');
        }
        try {
            $offset = 0;
            while ($offset < strlen($line)) {
                $written = @fwrite($this->stream, substr($line, $offset));
                if ($written === false || $written === 0) {
                    $this->abort('Cannot write the progress log.');
                }
                $offset += $written;
            }
            if (! @fflush($this->stream)) {
                $this->abort('Cannot flush the progress log.');
            }
        } finally {
            @flock($this->stream, LOCK_UN);
        }
    }

    private function abort(string $message): never
    {
        // PHPUnit converts thrown extension/subscriber errors into warnings.
        // Explicitly enabled progress must not silently degrade to a passing run.
        fwrite(STDERR, 'MarketCRM test progress error: '.$message.PHP_EOL);
        exit(2);
    }

    public function __destruct()
    {
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }
    }
}
