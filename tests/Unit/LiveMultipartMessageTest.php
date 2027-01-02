<?php

namespace Tests\Unit;

use App\Services\Medhoryn\LivePlainMessage;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class LiveMultipartMessageTest extends TestCase
{
    public function test_plain_alternative_is_selected(): void
    {
        $raw = "From: buyer@example.com\nContent-Type: multipart/alternative; boundary=abc\n\n--abc\nContent-Type: text/plain; charset=UTF-8\n\nPlease quote NE555P\n--abc\nContent-Type: text/html\n\n<p>Other text</p>\n--abc--\n";
        self::assertSame('Please quote NE555P', (new LivePlainMessage)->decode($raw)['body']);
    }

    public function test_incomplete_multipart_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        (new LivePlainMessage)->decode("From: buyer@example.com\nContent-Type: multipart/mixed; boundary=abc\n\n--abc\nContent-Type: text/plain\n\nHello");
    }
}
