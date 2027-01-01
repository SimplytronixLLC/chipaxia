<?php

namespace App\Services\Medhoryn;

final class HistoricalHeaderParser
{
    /** @return array<string, string> */
    public function parse(string $header): array
    {
        $header = preg_replace('/\\r?\\n[ \\t]+/', ' ', $header) ?? '';
        $fields = [];
        foreach (preg_split('/\\r?\\n/', $header) ?: [] as $line) {
            $parts = explode(':', $line, 2);
            if (count($parts) === 2) {
                $key = strtolower(trim($parts[0]));
                if (in_array($key, ['from', 'to', 'cc', 'subject', 'date', 'message-id', 'content-type', 'content-transfer-encoding'], true)) {
                    $fields[$key] = trim($parts[1]);
                }
            }
        }

        return $fields;
    }

    /** @return list<string> */
    public function addresses(string $value): array
    {
        preg_match_all('/[A-Z0-9.!#$%&\'*+\\/=?^_`{|}~-]+@[A-Z0-9.-]+\\.[A-Z]{2,63}/i', $value, $matches);

        return array_values(array_unique(array_filter(array_map('strtolower', $matches[0]), fn (string $email) => filter_var($email, FILTER_VALIDATE_EMAIL) !== false)));
    }
}
