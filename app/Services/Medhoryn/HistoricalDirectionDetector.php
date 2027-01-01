<?php

namespace App\Services\Medhoryn;

final class HistoricalDirectionDetector
{
    public function __construct(private HistoricalHeaderParser $parser) {}

    public function detect(string $header): string
    {
        $fields = $this->parser->parse($header);
        $internal = ['info@simplytronix.com', 'sales@simplytronix.com'];
        $from = $this->parser->addresses($fields['from'] ?? '');
        $to = $this->parser->addresses(($fields['to'] ?? '').', '.($fields['cc'] ?? ''));
        if (count($from) !== 1) {
            return 'direction_review';
        }
        if (in_array($from[0], $internal, true)) {
            return array_diff($to, $internal) !== [] ? 'outbound' : 'direction_review';
        }
        return array_intersect($to, $internal) !== [] ? 'inbound' : 'direction_review';
    }
}
