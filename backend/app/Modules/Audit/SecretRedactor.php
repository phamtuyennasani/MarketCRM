<?php

namespace App\Modules\Audit;

final class SecretRedactor
{
    /** @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    public function redact(array $data): array
    {
        $redacted = [];
        foreach ($data as $key => $value) {
            // Normalize common separators, including HTTP header names.
            $name = strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', (string) $key));
            if (preg_match('/password|token|authorization|secret|credential|cookie|privatekey|apikey|phone|email|address/', $name)) {
                $redacted[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $redacted[$key] = $this->redact($value);
            } elseif (is_scalar($value) || $value === null) {
                $redacted[$key] = $value;
            } else {
                $redacted[$key] = '[REDACTED]';
            }
        }

        return $redacted;
    }
}
