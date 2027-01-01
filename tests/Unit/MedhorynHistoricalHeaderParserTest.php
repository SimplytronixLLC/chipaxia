<?php

use App\Services\Medhoryn\HistoricalHeaderParser;

it('extracts folded historical headers and deduplicates addresses', function () {
    $parser = new HistoricalHeaderParser;
    $fields = $parser->parse("From: Buyer <BUYER@example.com>\r\nSubject: RFQ\r\n continuation\r\n");
    expect($fields['subject'])->toBe('RFQ continuation')
        ->and($parser->addresses($fields['from'].', buyer@example.com'))->toBe(['buyer@example.com']);
});
