<?php

use App\Services\Medhoryn\HistoricalMessageClassifier;

it('classifies historical messages conservatively', function () {
    $classifier = new HistoricalMessageClassifier;
    expect($classifier->classify('RFQ', 'Please quote 100 pieces'))->toBe('rfq_review')
        ->and($classifier->classify('RFQ', 'Please remove me'))->toBe('suppression_review')
        ->and($classifier->classify('Automatic reply', 'RFQ'))->toBe('automated')
        ->and($classifier->classify('Hello', 'Thank you'))->toBe('unclassified');
});
