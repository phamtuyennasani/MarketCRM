<?php

declare(strict_types=1);

namespace Tests\Support\ProgressFixtures;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Runs only when explicitly requested by the isolated progress Unit test. */
final class PreparationFailureFixture extends TestCase
{
    protected function setUp(): void
    {
        if (in_array($this->name(), ['test_first_setup_error', 'test_last_setup_error'], true)) {
            throw new RuntimeException('PRIVATE_PAYLOAD_SETUP_ERROR');
        }
        if ($this->name() === 'test_setup_assertion_failure') {
            self::fail('PRIVATE_PAYLOAD_SETUP_FAILURE');
        }
    }

    protected function tearDown(): void
    {
        if ($this->name() === 'test_pass_then_teardown_error') {
            throw new RuntimeException('PRIVATE_PAYLOAD_TEARDOWN_ERROR');
        }
    }

    public function test_first_setup_error(): void
    {
        self::fail('Unreachable body.');
    }

    public function test_setup_assertion_failure(): void
    {
        self::fail('Unreachable body.');
    }

    public function test_pass_then_teardown_error(): void
    {
        self::assertTrue(true);
    }

    public function test_normal_pass(): void
    {
        self::assertTrue(true);
    }

    public function test_last_setup_error(): void
    {
        self::fail('Unreachable body.');
    }
}
