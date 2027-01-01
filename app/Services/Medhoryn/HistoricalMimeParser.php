<?php

namespace App\Services\Medhoryn;

use RuntimeException;

final class HistoricalMimeParser
{
    /**
     * @return array{text: string, attachments: list<array{name: string, content: string}>}
     */
    public function parse(string $header, string $body): array
    {
        $limit = config('medhoryn.deferred_recovery_enabled') ? max(2097152, min(8388608, (int) config('medhoryn.deferred_message_max_bytes'))) : 2097152;
        if (strlen($header) + strlen($body) > $limit) {
            throw new RuntimeException('MIME message exceeds processing limit.');
        }
        $result = ['text' => '', 'attachments' => []];
        $this->walk($header, $body, $result, 0);

        return $result;
    }

    /** @param array{text: string, attachments: list<array{name: string, content: string}>} $result */
    private function walk(string $header, string $body, array &$result, int $depth): void
    {
        if ($depth > 5) {
            throw new RuntimeException('MIME nesting exceeds processing limit.');
        }
        $header = preg_replace('/\\r?\\n[ \\t]+/', ' ', $header) ?? '';
        preg_match('/^Content-Type:\\s*([^\\r\\n]+)/im', $header, $type);
        $contentType = $type[1] ?? 'text/plain';
        if (str_starts_with(strtolower($contentType), 'multipart/')) {
            if (! preg_match('/boundary\\s*=\\s*(?:"([^"]+)"|([^;\\s]+))/i', $contentType, $boundary)) {
                throw new RuntimeException('Missing MIME boundary.');
            }
            $marker = ($boundary[1] ?? '') !== '' ? $boundary[1] : ($boundary[2] ?? '');
            $parts = preg_split('/^--'.preg_quote($marker, '/').'(?:--)?[ \\t]*\\r?$/m', $body) ?: [];
            if (count($parts) > 52) {
                throw new RuntimeException('Too many MIME sections.');
            }
            foreach (array_slice($parts, 1, -1) as $part) {
                $sections = preg_split('/\\r?\\n\\r?\\n/', ltrim($part, "\r\n"), 2) ?: [];
                if (count($sections) === 2) {
                    $this->walk($sections[0], $sections[1], $result, $depth + 1);
                }
            }

            return;
        }
        if (preg_match('/^Content-Transfer-Encoding:\\s*base64/im', $header)) {
            $decoded = base64_decode($body, true);
            if ($decoded === false) {
                throw new RuntimeException('Invalid MIME encoding.');
            }
            $body = $decoded;
        } elseif (preg_match('/^Content-Transfer-Encoding:\\s*quoted-printable/im', $header)) {
            $body = quoted_printable_decode($body);
        }
        if (preg_match('/(?:filename|name)\\s*=\\s*(?:"([^"]+)"|([^;\\s]+))/i', $header, $name)) {
            $filename = basename(str_replace('\\\\', '/', ($name[1] ?? '') !== '' ? $name[1] : ($name[2] ?? '')));
            if (count($result['attachments']) >= 10) {
                throw new RuntimeException('Too many attachments.');
            }
            $result['attachments'][] = ['name' => $filename, 'content' => $body];
        } elseif (preg_match('/^text\\/(plain|html)/i', $contentType)) {
            $result['text'] = substr($result['text']."\n".strip_tags($body), 0, 65536);
        }
    }
}
