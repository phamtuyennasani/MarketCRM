<?php

namespace Tests\Support\Concurrency;

use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final readonly class WorkerContext
{
    public function __construct(
        public string $directory,
        public string $role,
        public string $runId,
        public array $parameters,
    ) {}

    public function signal(string $name, mixed $value = true): void
    {
        $path = $this->signalPath($name);
        $temporary = $path.'.'.$this->role.'.tmp';
        file_put_contents($temporary, json_encode($value, JSON_THROW_ON_ERROR), LOCK_EX);
        if (! rename($temporary, $path)) {
            throw new RuntimeException('Cannot publish concurrency signal.');
        }
    }

    public function waitFor(string $name, float $timeout = 10): mixed
    {
        $path = $this->signalPath($name);
        $this->waitUntil(fn () => is_file($path), "Missing signal {$name}", $timeout);

        return json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    }

    public function barrier(string $name, array $roles = ['a', 'b']): void
    {
        $this->signal($name.'.'.$this->role);
        foreach ($roles as $role) {
            $this->waitFor($name.'.'.$role);
        }
    }

    public function record(string $event, array $data = []): void
    {
        file_put_contents(
            $this->directory.'/'.$this->role.'.events.jsonl',
            json_encode(['event' => $event, ...$data], JSON_THROW_ON_ERROR).PHP_EOL,
            FILE_APPEND | LOCK_EX,
        );
    }

    public function waitForRequestResultInsert(int $connectionId): void
    {
        $this->waitUntil(function () use ($connectionId): bool {
            foreach (DB::select('SHOW FULL PROCESSLIST') as $process) {
                if ((int) $process->Id === $connectionId
                    && preg_match('/^insert\s+into\s+`?request_results`?\s/i', $process->Info ?? '') === 1) {
                    return true;
                }
            }

            return false;
        }, 'Competitor never reached the request_results INSERT while the first transaction held its key.');
        $this->record('database_contention_observed', ['connection_id' => $connectionId]);
    }

    private function waitUntil(Closure $condition, string $message, float $timeout = 10): void
    {
        $deadline = microtime(true) + $timeout;
        do {
            if ($condition()) {
                return;
            }
            usleep(10000);
        } while (microtime(true) < $deadline);

        throw new RuntimeException($message);
    }

    private function signalPath(string $name): string
    {
        if (preg_match('/^[a-zA-Z0-9_.-]+$/D', $name) !== 1) {
            throw new RuntimeException('Invalid concurrency signal name.');
        }

        return $this->directory.'/signal.'.$name.'.json';
    }
}
