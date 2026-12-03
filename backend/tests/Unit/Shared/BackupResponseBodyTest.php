<?php

declare(strict_types=1);

namespace Tests\Unit\Shared;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Support\Backup\ResponseBody;

final class BackupResponseBodyTest extends TestCase
{
    public function test_plain_and_empty_responses_preserve_their_exact_bytes(): void
    {
        self::assertSame("\0Tiếng Việt\r\n", ResponseBody::read(new Response("\0Tiếng Việt\r\n")));
        self::assertSame('', ResponseBody::read(new Response('', 204)));
    }

    public function test_binary_response_preserves_nul_and_unicode_without_printing_content(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'b12-body-');
        $bytes = "\0PNG\xff\r\nTiếng Việt";
        file_put_contents($file, $bytes);
        try {
            self::assertSame($bytes, ResponseBody::read(new BinaryFileResponse($file)));
        } finally {
            unlink($file);
        }
    }

    public function test_streamed_response_reads_send_content_instead_of_false_get_content(): void
    {
        $bytes = "\0ảnh\r\n";
        $response = new StreamedResponse(static function () use ($bytes): void {
            echo $bytes;
        });
        self::assertFalse($response->getContent());
        $level = ob_get_level();
        self::assertSame($bytes, ResponseBody::read($response));
        self::assertSame($level, ob_get_level());
    }

    public function test_stream_callback_extra_buffer_is_captured_in_the_correct_order(): void
    {
        $response = new StreamedResponse(static function (): void {
            echo 'before';
            ob_start();
            echo 'inside';
        });
        $level = ob_get_level();
        self::assertSame('beforeinside', ResponseBody::read($response));
        self::assertSame($level, ob_get_level());
    }

    public function test_stream_failure_discards_partial_output_and_restores_the_callers_buffer(): void
    {
        $original = ob_get_level();
        ob_start();
        try {
            echo 'prefix';
            $response = new StreamedResponse(static function (): void {
                echo 'PRIVATE_PARTIAL_BODY';
                ob_start();
                echo 'PRIVATE_NESTED_BODY';
                throw new RuntimeException('Controlled callback failure.');
            });
            try {
                ResponseBody::read($response);
                self::fail('The callback failure must propagate.');
            } catch (RuntimeException $error) {
                self::assertSame('Controlled callback failure.', $error->getMessage());
            }
            self::assertSame($original + 1, ob_get_level());
            echo 'suffix';
            self::assertSame('prefixsuffix', ob_get_contents());
        } finally {
            while (ob_get_level() > $original) {
                ob_end_clean();
            }
        }
        self::assertSame($original, ob_get_level());
    }

    public function test_a_missing_binary_file_fails_instead_of_becoming_empty_content(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'b12-body-');
        $response = new BinaryFileResponse($file);
        unlink($file);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Cannot read binary response bytes.');
        ResponseBody::read($response);
    }

    public function test_false_content_on_an_unknown_response_fails_closed(): void
    {
        $response = new class extends Response
        {
            public function getContent(): string|false
            {
                return false;
            }
        };
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Response did not expose readable bytes.');
        ResponseBody::read($response);
    }
}
