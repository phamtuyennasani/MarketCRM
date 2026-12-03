<?php

declare(strict_types=1);

// Standalone synthetic process regression: no Laravel bootstrap, DB, browser,
// HTTP socket or ChromeDriver port is used.
function browserProcessWaitForever(): never
{
    while (true) {
        usleep(100000);
    }
}

function browserProcessFixture(string $directory, string $mode): never
{
    $child = pcntl_fork();
    if ($child === -1) {
        exit(127);
    }
    if ($child === 0) {
        pcntl_async_signals(true);
        pcntl_signal(SIGTERM, SIG_IGN);
        browserProcessWaitForever();
    }
    file_put_contents($directory.'/pids.tmp', json_encode(['command' => getmypid(), 'descendant' => $child], JSON_THROW_ON_ERROR));
    rename($directory.'/pids.tmp', $directory.'/pids.json');
    if ($mode === 'complete') {
        exit(0);
    }
    browserProcessWaitForever();
}
if (($argv[1] ?? '') === '--fixture') {
    browserProcessFixture($argv[2], $argv[3]);
}

require dirname(__DIR__, 2).'/backend/vendor/autoload.php';
require dirname(__DIR__).'/browser-process.php';

use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Process;

if (($argv[1] ?? '') === '--parent-fixture') {
    $owned = CrmBrowserProcess::start([__FILE__, '--fixture', $argv[2], 'timeout'], dirname(__DIR__, 2), [], $argv[2].'/group');
    browserProcessWaitForever();
}

CrmBrowserProcess::assertSupported();
umask(0077);
$root = dirname(__DIR__, 2);
$directory = $root.'/.runtime/browser-process-check-'.bin2hex(random_bytes(6));
mkdir($directory, 0700);
$assertions = 0;
$checks = [];
$expect = static function (bool $condition) use (&$assertions): void {
    $assertions++;
    if (! $condition) {
        throw new RuntimeException('Synthetic browser process assertion failed.');
    }
};
$await = static function (callable $ready): void {
    $deadline = microtime(true) + 3;
    while (! $ready()) {
        if (microtime(true) >= $deadline) {
            throw new RuntimeException('Synthetic browser process readiness timed out.');
        }
        usleep(10000);
    }
};
$running = static function (int $pid): bool {
    $status = new Process(['ps', '-p', (string) $pid, '-o', 'stat='], timeout: 2);
    $status->run();

    return $status->isSuccessful() && trim($status->getOutput()) !== '' && ! str_starts_with(trim($status->getOutput()), 'Z');
};
$read = static function (string $path): string {
    $bytes = file_get_contents($path);
    if ($bytes === false) {
        throw new RuntimeException('Cannot read synthetic browser process metadata.');
    }

    return $bytes;
};

$binary = $directory.'/fake executable';
file_put_contents($binary, "#!/bin/sh\nexit 0\n");
chmod($binary, 0700);
$relative = substr($binary, strlen($root) + 1);
$canonical = CrmBrowserProcess::executable($relative);
$expect($canonical === $binary);
$output = '';
$probe = CrmBrowserProcess::start(['-r', 'echo getenv("BROWSER_FAKE_BINARY");exit(7);'], $root.'/backend', ['BROWSER_FAKE_BINARY' => $canonical], $directory.'/probe', static function (string $type, string $bytes) use (&$output): void {
    $output .= $bytes;
}, timeout: 2);
try {
    $await(static fn (): bool => ! $probe->isRunning());
    $expect($probe->exitCode() === 7 && $output === $binary);
} finally {
    $probe->stop(0.05);
}
$checks[] = 'relative_binary_canonical_and_exit_preserved';

$sentinel = CrmBrowserProcess::start(['-r', 'while(true){usleep(100000);}'], $root, [], $directory.'/sentinel');
try {
    foreach (['timeout', 'complete'] as $mode) {
        $case = $directory.'/'.$mode;
        mkdir($case, 0700);
        $owned = CrmBrowserProcess::start([__FILE__, '--fixture', $case, $mode], $root.'/backend', [], $case.'/group', timeout: $mode === 'timeout' ? 0.15 : 2);
        try {
            $await(static fn (): bool => is_file($case.'/pids.json'));
            $pids = json_decode($read($case.'/pids.json'), true, flags: JSON_THROW_ON_ERROR);
            $expect(is_int($pids['command']) && is_int($pids['descendant']) && $running($pids['descendant']));
            if ($mode === 'timeout') {
                $timedOut = false;
                try {
                    while ($owned->isRunning()) {
                        $owned->checkTimeout();
                        usleep(10000);
                    }
                } catch (RuntimeException $error) {
                    $timedOut = $error->getMessage() === 'Browser command timed out.';
                }
                $expect($timedOut);
            } else {
                $await(static fn (): bool => ! $owned->isRunning());
                $expect($owned->exitCode() === 0 && $running($pids['descendant']));
            }
        } finally {
            $owned->stop(0.05);
        }
        $await(static fn (): bool => ! $running($pids['command']) && ! $running($pids['descendant']));
        $expect($sentinel->isRunning());
        $checks[] = $mode === 'timeout' ? 'timeout_stops_term_ignoring_descendant' : 'completed_command_still_cleans_orphaned_descendant';
    }
    $case = $directory.'/parent-abort';
    mkdir($case, 0700);
    $parent = new Process([PHP_BINARY, __FILE__, '--parent-fixture', $case], $root, timeout: null);
    $parent->start();
    try {
        $await(static fn (): bool => is_file($case.'/pids.json') && is_file($case.'/group/ready.json'));
        $pids = json_decode($read($case.'/pids.json'), true, flags: JSON_THROW_ON_ERROR);
        $guardian = json_decode($read($case.'/group/ready.json'), true, flags: JSON_THROW_ON_ERROR)['pid'];
        $expect(is_int($guardian) && $running($guardian) && $running($pids['command']) && $running($pids['descendant']));
        $parent->signal(SIGKILL);
        try {
            $parent->wait();
        } catch (ProcessSignaledException $error) {
            if ($error->getSignal() !== SIGKILL) {
                throw $error;
            }
        }
        $await(static fn (): bool => ! $running($guardian) && ! $running($pids['command']) && ! $running($pids['descendant']));
        $expect($sentinel->isRunning());
        $checks[] = 'parent_sigkill_stops_owned_guardian_and_descendants';
    } finally {
        $parent->stop(0);
    }
    $ready = $directory.'/sentinel/ready.json';
    $original = $read($ready);
    file_put_contents($ready, str_replace('"token":"', '"token":"tampered-', $original));
    $rejected = false;
    try {
        $sentinel->stop(0);
    } catch (RuntimeException $error) {
        $rejected = $error->getMessage() === 'Refusing to signal an unverified browser process group.';
    } finally {
        file_put_contents($ready, $original);
    }
    $expect($rejected && $sentinel->isRunning());
    $checks[] = 'ownership_tamper_refuses_signal';
} finally {
    $sentinel->stop(0.05);
}

$missing = new Process([PHP_BINARY, '-d', 'disable_functions=pcntl_fork', '-r', 'require $argv[1];CrmBrowserProcess::assertSupported();', dirname(__DIR__).'/browser-process.php'], timeout: 3);
$missing->run();
$expect(! $missing->isSuccessful() && str_contains($missing->getErrorOutput().$missing->getOutput(), 'requires POSIX PHP with pcntl and posix'));
$checks[] = 'missing_prerequisite_fails_before_launch';
echo json_encode(['status' => 'PASS', 'checks' => $checks, 'assertions' => $assertions, 'database_connections' => 0, 'browser_processes' => 0, 'port_9515_used' => false], JSON_THROW_ON_ERROR).PHP_EOL;
