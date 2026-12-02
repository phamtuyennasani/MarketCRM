<?php

namespace App\Logging;

use App\Modules\Audit\SecretRedactor;
use Illuminate\Log\Logger;
use Monolog\LogRecord;

final class SanitizeLogs
{
    public function __construct(private SecretRedactor $redactor) {}

    public function __invoke(Logger $logger): void
    {
        // Monolog runs processors in stack order. Sanitization must run after
        // placeholder interpolation; otherwise a later processor can reintroduce secrets.
        $processors = $logger->getProcessors();
        foreach ($processors as $processor) {
            $logger->popProcessor();
        }
        $logger->pushProcessor(fn (LogRecord $record): LogRecord => $record->with(
            message: $this->message($record->message),
            context: $this->context($record->context),
            extra: $this->context($record->extra),
        ));
        foreach (array_reverse($processors) as $processor) {
            $logger->pushProcessor($processor);
        }
        // Mask sensitive fields before a placeholder processor copies their
        // values into an unlabelled message (e.g. "Failed: {password}").
        $logger->pushProcessor(fn (LogRecord $record): LogRecord => $record->with(
            context: $this->context($record->context),
            extra: $this->context($record->extra),
        ));
    }

    /**
     * @param  array<array-key, mixed>  $context
     * @return array<array-key, mixed>
     */
    private function context(array $context): array
    {
        $context = $this->redactor->redact($context);
        foreach ($context as $key => $value) {
            if (in_array(strtolower((string) $key), ['sql', 'query', 'bindings'], true)) {
                $context[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $context[$key] = $this->context($value);
            } elseif (is_string($value)) {
                $context[$key] = $this->message($value);
            }
        }

        return $context;
    }

    private function message(string $message): string
    {
        // SQL exception prefixes can also contain input, e.g. "Duplicate entry".
        // Keep only a non-sensitive SQLSTATE; correlation and errno live in context.
        if (preg_match('/\bSQLSTATE\[([A-Z0-9]+)\]/i', $message, $matches)) {
            return 'Database error SQLSTATE['.$matches[1].'] [REDACTED]';
        }
        if (preg_match('/\bSQL:|\bDuplicate entry\b/i', $message)) {
            return 'Database error [REDACTED]';
        }
        $message = preg_replace('/\bBearer\s+[^\s,;]+/i', 'Bearer [REDACTED]', $message);
        $message = preg_replace('/\b(password|token|secret|api_key)\s*[=:]\s*("[^"]*"|\x27[^\x27]*\x27|[^\s,;]+)/i', '$1=[REDACTED]', $message);

        return preg_replace('/\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b/i', '[REDACTED]', $message);
    }
}
