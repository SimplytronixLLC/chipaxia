<?php

use App\Services\Medhoryn\ReplyIntentClassifier;

it('prioritizes suppression over commercial signals', function () {
    expect((new ReplyIntentClassifier)->classify('Please quote. Also unsubscribe me.'))
        ->toBe(['intent' => 'suppression_review', 'review_required' => true]);
});

it('stages genuine looking requests without creating RFQs', function () {
    expect((new ReplyIntentClassifier)->classify('Please quote STM32F103'))
        ->toBe(['intent' => 'rfq_review', 'review_required' => true]);
});

it('requires review for unknown replies', function () {
    expect((new ReplyIntentClassifier)->classify('Hello'))
        ->toBe(['intent' => 'unknown', 'review_required' => true]);
});
