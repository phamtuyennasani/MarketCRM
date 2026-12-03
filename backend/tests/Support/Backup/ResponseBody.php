<?php

declare(strict_types=1);

namespace Tests\Support\Backup;

use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class ResponseBody
{
    public static function read(Response $response): string
    {
        if ($response instanceof BinaryFileResponse) {
            try {
                $bytes = @file_get_contents($response->getFile()->getPathname());
            } catch (Throwable $error) {
                throw new RuntimeException('Cannot read binary response bytes.', previous: $error);
            }
            if (! is_string($bytes)) {
                throw new RuntimeException('Cannot read binary response bytes.');
            }

            return $bytes;
        }
        if ($response instanceof StreamedResponse) {
            $originalLevel = ob_get_level();
            if (! ob_start()) {
                throw new RuntimeException('Cannot capture streamed response bytes.');
            }
            try {
                $response->sendContent();
                // Flush only callback-created buffers into our private buffer.
                while (ob_get_level() > $originalLevel + 1) {
                    if (! ob_end_flush()) {
                        throw new RuntimeException('Cannot finish streamed response capture.');
                    }
                }
                if (ob_get_level() !== $originalLevel + 1) {
                    throw new RuntimeException('Streamed response changed its capture buffer.');
                }
                $bytes = ob_get_contents();
                if (! is_string($bytes)) {
                    throw new RuntimeException('Cannot read streamed response bytes.');
                }

                return $bytes;
            } finally {
                // A callback that fails after writing must not leak partial bytes.
                while (ob_get_level() > $originalLevel) {
                    if (! ob_end_clean()) {
                        throw new RuntimeException('Cannot restore response output buffers.');
                    }
                }
            }
        }
        $bytes = $response->getContent();
        if (! is_string($bytes)) {
            throw new RuntimeException('Response did not expose readable bytes.');
        }

        return $bytes;
    }
}
