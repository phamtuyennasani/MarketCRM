<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class TestProgressTest extends TestCase
{
    public function test_preparation_and_teardown_failures_emit_one_final_terminal_record_without_payload(): void
    {
        $backend = dirname(__DIR__, 3);
        $basename = 'progress-preparation-'.bin2hex(random_bytes(8)).'.jsonl';
        $path = $backend.'/storage/logs/'.$basename;
        try {
            $process = new Process([PHP_BINARY, 'vendor/bin/phpunit', '--configuration=phpunit.xml', 'tests/Support/ProgressFixtures/PreparationFailureFixture.php'],
                $backend, ['CRM_TEST_PROGRESS_LOG' => $basename], timeout: 30);
            $process->run();
            self::assertNotSame(0, $process->getExitCode());
            $raw = file_get_contents($path);
            self::assertIsString($raw);
            self::assertStringNotContainsString('PRIVATE_PAYLOAD', $raw);
            $records = array_map(fn (string $row): array => json_decode($row, true, flags: JSON_THROW_ON_ERROR), file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
            $starts = [];
            $finishes = [];
            $statuses = [];
            foreach ($records as $record) {
                $keys = array_keys($record);
                sort($keys);
                self::assertSame(['at_utc', 'event', 'pid', 'status', 'test_id'], $keys);
                self::assertGreaterThan(0, $record['pid']);
                self::assertNotFalse(DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s.u\Z', $record['at_utc'], new DateTimeZone('UTC')));
                if ($record['event'] === 'test.started') {
                    $starts[$record['test_id']] = ($starts[$record['test_id']] ?? 0) + 1;
                }
                if ($record['event'] === 'test.finished') {
                    $finishes[$record['test_id']] = ($finishes[$record['test_id']] ?? 0) + 1;
                    $statuses[$record['test_id']] = $record['status'];
                }
            }
            self::assertCount(5, $starts);
            self::assertSame($starts, $finishes);
            foreach ($finishes as $count) {
                self::assertSame(1, $count);
            }
            $class = 'Tests\\Support\\ProgressFixtures\\PreparationFailureFixture::';
            self::assertSame('ERRORED', $statuses[$class.'test_first_setup_error']);
            self::assertSame('FAILED', $statuses[$class.'test_setup_assertion_failure']);
            self::assertSame('ERRORED', $statuses[$class.'test_pass_then_teardown_error']);
            self::assertSame('PASSED', $statuses[$class.'test_normal_pass']);
            self::assertSame('ERRORED', $statuses[$class.'test_last_setup_error']);
            self::assertSame('run.finished', $records[array_key_last($records)]['event']);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
