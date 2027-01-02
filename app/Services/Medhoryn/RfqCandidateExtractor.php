<?php
namespace App\Services\Medhoryn;

final class RfqCandidateExtractor
{
    public function __construct(private ReplyIntentClassifier $classifier) {}

    public function extract(string $text): array
    {
        $text = substr($text, 0, 16000);
        $text = preg_split('/^\s*(?:On .+ wrote:|-----Original Message-----|From:|Sent:|>)/mi', $text, 2)[0];
        $intent = $this->classifier->classify($text)['intent'];
        $items = [];
        if (in_array($intent, ['rfq_review', 'quotation_review'], true) && !preg_match('/\b(?:not interested|no requirements?|cancel|previous order|already purchased)\b/i', $text)) {
            preg_match_all('/\b(?:PN|MPN|part number)\s*:\s*([A-Z0-9][A-Z0-9._+\/-]{0,79})[ \t,;]+(?:qty|quantity)\s*:\s*([1-9][0-9]{0,11})(?![0-9.,])/i', $text, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $key = strtoupper($match[1]).':'.$match[2];
                $items[$key] = ['part_number'=>$match[1], 'quantity'=>(int)$match[2]];
            }
        }
        return ['intent'=>$intent, 'review_required'=>true, 'items'=>array_values($items)];
    }
}
