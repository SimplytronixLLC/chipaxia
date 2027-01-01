<?php

namespace App\Services\Medhoryn;

final class HistoricalMessageClassifier
{
    public function classify(string $subject, string $body): string
    {
        $text = substr($subject.' '. $body, 0, 65536);
        if (preg_match('/\\b(unsubscribe|remove me|stop sending|do not contact)\\b/i', $text)) {
            return 'suppression_review';
        }
        if (preg_match('/\\b(automatic reply|out of office|delivery failure|undeliverable)\\b/i', $text)) {
            return 'automated';
        }
        if (preg_match('/\\b(purchase order|order confirmation)\\b/i', $text)) {
            return 'order_review';
        }
        if (preg_match('/\\b(rfq|request for quotation|request for quote)\\b/i', $text)) {
            return 'rfq_review';
        }
        if (preg_match('/\\b(quotation|unit price|lead time)\\b/i', $text)) {
            return 'quotation_review';
        }

        return 'unclassified';
    }
}
