<?php

namespace App\Services\Medhoryn;

final class ReplyIntentClassifier
{
    /** @return array{intent: string, review_required: bool} */
    public function classify(string $text): array
    {
        $text = mb_strtolower(mb_substr($text, 0, 16000));
        $rules = [
            'suppression_review' => '/\\b(unsubscribe|remove me|stop (emailing|sending)|do not contact)\\b/u',
            'hard_bounce_review' => '/\b5\.1\.1\b/u',
            'soft_bounce_review' => '/\b4\.[0-9]{1,3}\.[0-9]{1,3}\b/u',
            'automated_review' => '/\\b(out of office|automatic reply|delivery failure|undeliverable)\\b/u',
            'departure_review' => '/\\b(no longer (with|works)|left the company)\\b/u',
            'rfq_review' => '/\\b(rfq|request for quotation|please quote|request for quote)\\b/u',
            'quotation_review' => '/\\b(unit price|lead time|quotation)\\b/u',
            'negative_review' => '/\\b(not interested|no requirements?|no demand)\\b/u',
        ];
        foreach ($rules as $intent => $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return ['intent' => $intent, 'review_required' => true];
            }
        }
        return ['intent' => 'unknown', 'review_required' => true];
    }
}
