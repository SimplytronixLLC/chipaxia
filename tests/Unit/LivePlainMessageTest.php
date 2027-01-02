<?php

namespace Tests\Unit;

use App\Services\Medhoryn\LivePlainMessage;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class LivePlainMessageTest extends TestCase
{
    public function test_decodes_plain_base64(): void
    {
        $result = (new LivePlainMessage)->decode("From: Buyer <buyer@example.com>\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".base64_encode('Please quote NE555P'));
        self::assertSame(['sender' => 'buyer@example.com', 'body' => 'Please quote NE555P'], $result);
    }

    public function test_rejects_multipart(): void
    {
        $this->expectException(RuntimeException::class);
        (new LivePlainMessage)->decode("From: buyer@example.com\r\nContent-Type: multipart/mixed; boundary=x\r\n\r\nbody");
    }

    public function test_rejects_duplicate_sender(): void
    {
        $this->expectException(RuntimeException::class);
        (new LivePlainMessage)->decode("From: buyer@example.com\r\nFrom: other@example.com\r\n\r\nbody");
    }
}
