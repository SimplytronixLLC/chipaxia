<?php

use App\Services\Medhoryn\HistoricalMimeParser;

uses(\Tests\TestCase::class);

it('decodes a plain text message', function () {
    $result = (new HistoricalMimeParser)->parse("Content-Type: text/plain\r\nContent-Transfer-Encoding: base64", base64_encode('RFQ 100 pieces'));
    expect(trim($result['text']))->toBe('RFQ 100 pieces')->and($result['attachments'])->toBe([]);
});

it('separates multipart text and attachment content', function () {
    $body = "--test\r\nContent-Type: text/plain\r\n\r\nPlease quote\r\n--test\r\nContent-Type: text/csv\r\nContent-Disposition: attachment; filename=\"parts.csv\"\r\nContent-Transfer-Encoding: base64\r\n\r\n".base64_encode("MPN,Qty\nNE555,100")."\r\n--test--\r\n";
    $result = (new HistoricalMimeParser)->parse('Content-Type: multipart/mixed; boundary="test"', $body);
    expect(trim($result['text']))->toBe('Please quote')->and($result['attachments'][0]['name'])->toBe('parts.csv')->and($result['attachments'][0]['content'])->toBe("MPN,Qty\nNE555,100");
});
