<?php

declare(strict_types=1);

use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Process;

/** Test-only POSIX supervisor; its live leader reserves the owned process group. */
final class CrmBrowserProcess
{
    private ?int $completedExit = null;

    private bool $stopped = false;

    private function __construct(private Process $process, private string $directory, private string $token, private ?float $deadline) {}

    public static function assertSupported(): void
    {
        foreach (['pcntl_fork', 'pcntl_exec', 'pcntl_async_signals', 'pcntl_signal', 'pcntl_waitpid', 'posix_setsid', 'posix_getppid', 'posix_getpgid', 'posix_getsid', 'posix_kill'] as $function) {
            if (PHP_OS_FAMILY === 'Windows' || ! function_exists($function)) {
                throw new RuntimeException('The isolated browser runner requires POSIX PHP with pcntl and posix (macOS/Linux).');
            }
        }
    }

    public static function executable(string $path): string
    {
        $resolved = realpath($path);
        if ($resolved === false || ! is_file($resolved) || ! is_executable($resolved)) {
            throw new InvalidArgumentException('Browser binary must name an existing executable file.');
        }

        return $resolved;
    }

    /**
     * @param  list<string>  $arguments  Arguments for this same PHP binary, not a shell command.
     * @param  array<string,string>  $environment
     */
    public static function start(array $arguments, string $cwd, array $environment, string $directory, ?callable $output = null, ?float $timeout = null): self
    {
        self::assertSupported();
        if (file_exists($directory) || ! mkdir($directory, 0700)) {
            throw new RuntimeException('A fresh private browser process directory is required.');
        }
        $token = bin2hex(random_bytes(32));
        $process = new Process([PHP_BINARY, __FILE__, '--supervise', $directory, $token, json_encode($arguments, JSON_THROW_ON_ERROR)], $cwd, $environment, timeout: null);
        $owned = new self($process, $directory, $token, $timeout === null ? null : microtime(true) + $timeout);
        $process->start($output);
        for ($attempt = 0; $attempt < 100; $attempt++) {
            if (is_file($directory.'/ready.json')) {
                $owned->assertOwner();

                return $owned;
            }
            if (! $process->isRunning()) {
                throw new RuntimeException('Browser process supervisor exited before ownership was established.');
            }
            usleep(20000);
        }
        throw new RuntimeException('Browser process supervisor ownership timed out.');
    }

    /** @phpstan-impure Observes changing operating-system process state. */
    public function isRunning(): bool
    {
        $alive = $this->guardianRunning();

        return $this->exitCode() === null && $alive;
    }

    public function exitCode(): ?int
    {
        if ($this->completedExit === null && is_file($this->directory.'/result.json')) {
            $result = self::read($this->directory.'/result.json');
            if (($result['token'] ?? null) !== $this->token || ($result['pid'] ?? null) !== $this->process->getPid()
                || ! is_int($result['exit_code'] ?? null) || $result['exit_code'] < 0 || $result['exit_code'] > 255) {
                throw new RuntimeException('Browser command completion does not match its owned supervisor.');
            }
            $this->completedExit = $result['exit_code'];
        }

        return $this->completedExit;
    }

    public function checkTimeout(): void
    {
        // Symfony's timeout handler stops only its immediate PID. Leave the
        // guardian alive so finally can terminate the entire verified group.
        if ($this->deadline !== null && microtime(true) > $this->deadline) {
            throw new RuntimeException('Browser command timed out.');
        }
    }

    public function stop(float $grace = 0.5): void
    {
        if ($this->stopped) {
            return;
        }
        $this->process->setTimeout(null);
        if ($this->guardianRunning()) {
            $killed = false;
            $pid = $this->assertOwner();
            // The guardian ignores TERM and stays alive, preventing group-ID
            // reuse while the real command and its descendants shut down.
            if (! posix_kill(-$pid, SIGTERM)) {
                throw new RuntimeException('Cannot terminate the owned browser process group.');
            }
            $deadline = microtime(true) + max(0, $grace);
            while ($this->guardianRunning() && microtime(true) < $deadline) {
                usleep(10000);
            }
            if ($this->guardianRunning()) {
                $this->assertOwner();
                if (! posix_kill(-$pid, SIGKILL)) {
                    throw new RuntimeException('Cannot stop the owned browser process group.');
                }
                $killed = true;
            }
            try {
                $this->process->wait();
            } catch (ProcessSignaledException $error) {
                if (! $killed || $error->getSignal() !== SIGKILL) {
                    throw $error;
                }
            }
        }
        $this->stopped = true;
    }

    public function __destruct()
    {
        try {
            $this->stop(0);
        } catch (Throwable) {
            // Explicit finally cleanup reports errors; shutdown is best effort.
        }
    }

    /** @phpstan-impure Drains output and refreshes operating-system process state. */
    private function guardianRunning(): bool
    {
        return $this->process->isRunning();
    }

    private function assertOwner(): int
    {
        $ready = self::read($this->directory.'/ready.json');
        $pid = $this->process->getPid();
        if ($pid === null || $pid <= 1 || ($ready['token'] ?? null) !== $this->token || ($ready['pid'] ?? null) !== $pid
            || ($ready['group'] ?? null) !== $pid || ($ready['session'] ?? null) !== $pid
            || posix_getpgid($pid) !== $pid || posix_getsid($pid) !== $pid) {
            throw new RuntimeException('Refusing to signal an unverified browser process group.');
        }

        return $pid;
    }

    /** @return array<array-key,mixed> */
    private static function read(string $path): array
    {
        $bytes = file_get_contents($path);
        if ($bytes === false) {
            throw new RuntimeException('Cannot read private browser process metadata.');
        }

        $value = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($value)) {
            throw new RuntimeException('Invalid private browser process metadata.');
        }

        return $value;
    }

    /** @param array<string,mixed> $value */
    private static function write(string $path, array $value): void
    {
        $temporary = $path.'.tmp';
        $stream = fopen($temporary, 'xb');
        if ($stream === false) {
            throw new RuntimeException('Cannot create private browser process metadata.');
        }
        try {
            chmod($temporary, 0600);
            $bytes = json_encode($value, JSON_THROW_ON_ERROR);
            if (fwrite($stream, $bytes) !== strlen($bytes)) {
                throw new RuntimeException('Cannot write private browser process metadata.');
            }
        } finally {
            fclose($stream);
        }
        if (! rename($temporary, $path)) {
            throw new RuntimeException('Cannot publish private browser process metadata.');
        }
    }

    /** @param list<string> $arguments */
    public static function supervise(string $directory, string $token, array $arguments): never
    {
        self::assertSupported();
        if (preg_match('/\A[a-f0-9]{64}\z/D', $token) !== 1 || ! is_dir($directory) || (fileperms($directory) & 0077) !== 0
            || $arguments === []) {
            throw new RuntimeException('Invalid browser supervisor launch.');
        }
        $parent = posix_getppid();
        $pid = getmypid();
        if ($parent <= 1 || $pid === false || posix_setsid() !== $pid) {
            throw new RuntimeException('Cannot establish an owned browser process session.');
        }
        pcntl_async_signals(true);
        pcntl_signal(SIGTERM, static function (): void {});
        pcntl_signal(SIGINT, static function (): void {});
        self::write($directory.'/ready.json', ['token' => $token, 'pid' => $pid, 'group' => $pid, 'session' => $pid]);
        $child = pcntl_fork();
        if ($child === -1) {
            throw new RuntimeException('Cannot fork browser command.');
        }
        if ($child === 0) {
            pcntl_signal(SIGTERM, SIG_DFL);
            pcntl_signal(SIGINT, SIG_DFL);
            pcntl_exec(PHP_BINARY, $arguments);
            fwrite(STDERR, "Cannot execute browser PHP command.\n");
            exit(127);
        }
        $completed = false;
        while (true) {
            if (posix_getppid() !== $parent) {
                // The original runner was killed without finally/destructors.
                // This live session leader still reserves this exact group.
                posix_kill(-$pid, SIGTERM);
                usleep(500000);
                posix_kill(-$pid, SIGKILL);
                exit(1);
            }
            if (! $completed) {
                $waited = pcntl_waitpid($child, $status, WNOHANG);
                if ($waited === $child) {
                    $exit = pcntl_wifexited($status) ? pcntl_wexitstatus($status) : 128 + pcntl_wtermsig($status);
                    self::write($directory.'/result.json', ['token' => $token, 'pid' => $pid, 'exit_code' => $exit]);
                    $completed = true;
                } elseif ($waited === -1 && pcntl_get_last_error() !== PCNTL_EINTR) {
                    throw new RuntimeException('Cannot observe browser command completion.');
                }
            }
            usleep(20000);
        }
    }

    /** @return list<string> */
    public static function decodeArguments(string $json): array
    {
        $decoded = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($decoded) || ! array_is_list($decoded)) {
            throw new RuntimeException('Invalid browser PHP argument list.');
        }
        $arguments = [];
        foreach ($decoded as $argument) {
            if (! is_string($argument) || str_contains($argument, "\0")) {
                throw new RuntimeException('Invalid browser PHP argument.');
            }
            $arguments[] = $argument;
        }

        return $arguments;
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__ && ($argv[1] ?? null) === '--supervise') {
    try {
        if (count($argv) !== 5) {
            throw new RuntimeException('Invalid browser supervisor arguments.');
        }
        CrmBrowserProcess::supervise($argv[2], $argv[3], CrmBrowserProcess::decodeArguments($argv[4]));
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");
        $pid = getmypid();
        if ($pid !== false && function_exists('posix_getpgid') && function_exists('posix_getsid') && posix_getpgid($pid) === $pid && posix_getsid($pid) === $pid) {
            posix_kill(-$pid, SIGKILL);
        }
        exit(1);
    }
}
