<?php

namespace App\Services\Medhoryn;

final class LocalReplyModel
{
    /** @return list<string> */
    private function tokens(string $text): array
    {
        preg_match_all('/[\\p{L}]{2,32}/u', mb_strtolower(mb_substr($text, 0, 2000)), $matches);
        return array_slice($matches[0], 0, 200);
    }

    /**
     * @param list<array{text: string, label: string}> $examples
     * @return array<string, mixed>
     */
    public function train(array $examples): array
    {
        $model = ['documents' => [], 'counts' => [], 'totals' => [], 'vocabulary' => []];
        foreach (array_slice($examples, 0, 2000) as $example) {
            $label = $example['label'];
            if (! in_array($label, ['unsubscribe', 'genuine_reply', 'confirmed_rfq', 'hard_bounce', 'confirmed_departure'], true)) {
                continue;
            }
            $model['documents'][$label] = ($model['documents'][$label] ?? 0) + 1;
            foreach ($this->tokens($example['text']) as $token) {
                if (! isset($model['vocabulary'][$token]) && count($model['vocabulary']) >= 10000) {
                    continue;
                }
                $model['vocabulary'][$token] = true;
                $model['counts'][$label][$token] = ($model['counts'][$label][$token] ?? 0) + 1;
                $model['totals'][$label] = ($model['totals'][$label] ?? 0) + 1;
            }
        }
        return $model;
    }

    /** @param array<string, mixed> $model */
    public function predict(array $model, string $text): ?string
    {
        if (count($model['documents']) < 2 || min($model['documents']) < 10) {
            return null;
        }
        $tokens = array_filter($this->tokens($text), fn ($token) => isset($model['vocabulary'][$token]));
        if (count($tokens) < 2) {
            return null;
        }
        $scores = [];
        foreach ($model['documents'] as $label => $count) {
            $score = log($count / array_sum($model['documents']));
            foreach ($tokens as $token) {
                $score += log((1 + ($model['counts'][$label][$token] ?? 0)) / (($model['totals'][$label] ?? 0) + count($model['vocabulary'])));
            }
            $scores[$label] = $score;
        }
        arsort($scores);
        $values = array_values($scores);
        $winner = array_key_first($scores);

        return is_string($winner) && $values[0] - $values[1] >= log(3) ? $winner : null;
    }
}
