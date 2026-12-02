<?php

namespace Tests\Feature\Core\Shared;

use App\Logging\SanitizeLogs;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Log\Logger;
use Illuminate\Support\Facades\Log;
use PDOException;

class LoggingContractTest extends TestCase
{
    public function test_log_sink_redacts_credentials_pii_and_sql_bindings_while_retaining_correlation(): void
    {
        $contents = $this->captureLog(function (Logger $logger): void {
            $logger->info('Failed Bearer private-bearer token=private-token user@example.test SQL: insert into users values (private-binding)', [
                'request_id' => 'server-request-id',
                'request_key' => 'command-key',
                'operation' => 'sale.post',
                'nested' => ['password' => 'private-password', 'phone' => '0901234567', 'Authorization' => 'private-auth'],
                'quantity_kg' => '12.350',
            ]);
        });

        foreach (['private-bearer', 'private-token', 'private-binding', 'private-password', 'private-auth', 'user@example.test', '0901234567'] as $secret) {
            $this->assertStringNotContainsString($secret, $contents);
        }
        foreach (['server-request-id', 'command-key', 'sale.post', '12.350', '[REDACTED]'] as $expected) {
            $this->assertStringContainsString($expected, $contents);
        }
    }

    public function test_placeholder_interpolation_and_nested_context_strings_cannot_reintroduce_secrets(): void
    {
        $contents = $this->captureLog(function (Logger $logger): void {
            $logger->warning('Failed {detail}; public action {operation}', [
                'detail' => 'Bearer placeholder-secret placeholder@example.test',
                'nested' => [['event_detail' => 'token=nested-secret nested@example.test']],
                'request_id' => 'placeholder-request-id',
                'request_key' => 'placeholder-command-key',
                'operation' => 'sale.post',
                'quantity_kg' => '12.350',
            ]);
        });

        foreach (['placeholder-secret', 'placeholder@example.test', 'nested-secret', 'nested@example.test', '{detail}', '{operation}'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $contents);
        }
        foreach (['Failed', 'public action sale.post', 'placeholder-request-id', 'placeholder-command-key', '12.350', '[REDACTED]'] as $expected) {
            $this->assertStringContainsString($expected, $contents);
        }
    }

    public function test_duplicate_key_exception_hides_phone_in_prefix_and_query_bindings(): void
    {
        $previous = new PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '0901234567' for key 'customers_phone_unique'");
        $previous->errorInfo = ['23000', 1062, $previous->getMessage()];
        $exception = new QueryException(
            'mysql',
            'insert into customers (phone, note) values (?, ?)',
            ['0901234567', 'private-query-binding'],
            $previous,
        );
        $this->assertStringContainsString('0901234567', $exception->getMessage());
        $this->assertStringContainsString('private-query-binding', $exception->getMessage());

        $contents = $this->captureLog(function (Logger $logger) use ($exception): void {
            $logger->error($exception->getMessage(), [
                'request_id' => 'duplicate-request-id',
                'request_key' => 'duplicate-command-key',
                'operation' => 'customer.create',
                'quantity_kg' => '12.350',
                'mysql_errno' => 1062,
            ]);
        });

        foreach (['0901234567', 'private-query-binding'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $contents);
        }
        foreach (['duplicate-request-id', 'duplicate-command-key', 'customer.create', '12.350', '1062', '[REDACTED]'] as $expected) {
            $this->assertStringContainsString($expected, $contents);
        }
    }

    public function test_sensitive_context_values_are_redacted_before_placeholder_interpolation(): void
    {
        $contents = $this->captureLog(function (Logger $logger): void {
            $logger->warning('Authentication failed: {password}; {token}; {phone}; {address}; action {operation}', [
                'password' => 'plain-password-value',
                'token' => 'plain-token-value',
                'phone' => '0902345678',
                'address' => '123 Private Street',
                'request_id' => 'sensitive-placeholder-request-id',
                'request_key' => 'sensitive-placeholder-command-key',
                'operation' => 'sale.post',
                'quantity_kg' => '12.350',
            ]);
        });

        foreach (['plain-password-value', 'plain-token-value', '0902345678', '123 Private Street', '{password}', '{token}', '{phone}', '{address}'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $contents);
        }
        foreach (['Authentication failed', 'action sale.post', 'sensitive-placeholder-request-id', 'sensitive-placeholder-command-key', '12.350', '[REDACTED]'] as $expected) {
            $this->assertStringContainsString($expected, $contents);
        }
    }

    private function captureLog(Closure $write): string
    {
        $path = tempnam(sys_get_temp_dir(), 'marketcrm-log-');
        try {
            config(['logging.channels.sanitized_test' => [
                'driver' => 'single',
                'path' => $path,
                'tap' => [SanitizeLogs::class],
                'replace_placeholders' => true,
            ]]);
            $write(Log::channel('sanitized_test'));
            $contents = file_get_contents($path);
            $this->assertIsString($contents);

            return $contents;
        } finally {
            @unlink($path);
        }
    }
}
