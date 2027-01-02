<?php

namespace App\Services\Medhoryn;

use RuntimeException;

final class LivePlainMessage
{
    public function decode(string $raw): array
    {
        if (strlen($raw) > 2097152) {
            throw new RuntimeException('Message too large');
        }
        $parts = preg_split('/\r?\n\r?\n/', $raw, 2);
        if (count($parts ?: []) !== 2 || strlen($parts[0]) > 65536) {
            throw new RuntimeException('Invalid headers');
        }
        $headers = [];
        foreach (explode("\n", preg_replace('/\r?\n[ \t]+/', ' ', $parts[0])) as $line) {
            if (! preg_match('/^([a-zA-Z0-9-]+):\s*(.*)$/D', rtrim($line, "\r"), $m)) {
                throw new RuntimeException('Invalid header');
            }
            $headers[strtolower($m[1])][] = $m[2];
        }
        $from = $headers['from'] ?? [];
        if (count($from) !== 1) {
            throw new RuntimeException('Ambiguous sender');
        }
        $sender = trim($from[0]);
        if (preg_match('/^[^<>]*<([^<>]+)>$/D', $sender, $m)) {
            $sender = $m[1];
        }
        if (! filter_var($sender, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Invalid sender');
        }
        foreach (['content-type', 'content-transfer-encoding', 'content-disposition'] as $key) {
            if (count($headers[$key] ?? []) > 1) {
                throw new RuntimeException('Ambiguous MIME');
            }
        }
        $type = $headers['content-type'][0] ?? 'text/plain; charset=us-ascii';
        if (preg_match('/^multipart\/(alternative|mixed)\s*;/i', $type)) {
            if (isset($headers['content-disposition']) || ! in_array(strtolower(trim($headers['content-transfer-encoding'][0] ?? '7bit')), ['7bit', '8bit'], true)) {
                throw new RuntimeException('Unsupported multipart envelope');
            }
            if (! preg_match('/(?:^|;)\s*boundary\s*=\s*(?:"([^"\r\n]+)"|([^;\s]+))/i', $type, $boundary)) {
                throw new RuntimeException('Missing boundary');
            }
            $token = $boundary[1] !== '' ? $boundary[1] : $boundary[2];
            if (strlen($token) > 70) {
                throw new RuntimeException('Invalid boundary');
            }
            $lines = explode("\n", str_replace("\r\n", "\n", $parts[1]));
            $entities = [];
            $current = null;
            $closed = false;
            foreach ($lines as $line) {
                if (rtrim($line, " \t") === '--'.$token.'--') {
                    if ($current === null) {
                        throw new RuntimeException('Invalid multipart');
                    }
                    $entities[] = implode("\n", $current);
                    $closed = true;
                    break;
                }
                if (rtrim($line, " \t") === '--'.$token) {
                    if ($current !== null) {
                        $entities[] = implode("\n", $current);
                    }
                    if (count($entities) >= 20) {
                        throw new RuntimeException('Too many parts');
                    }
                    $current = [];

                    continue;
                }
                if ($current !== null) {
                    $current[] = $line;
                }
            }
            if (! $closed) {
                throw new RuntimeException('Incomplete multipart');
            }
            $plain = [];
            foreach ($entities as $entity) {
                $pair = preg_split('/\n\n/', $entity, 2);
                if (count($pair ?: []) !== 2) {
                    throw new RuntimeException('Invalid part');
                }
                $head = preg_replace('/\n[ \t]+/', ' ', $pair[0]);
                if (preg_match('/^from:/im', $head)) {
                    throw new RuntimeException('Nested sender');
                }
                if (preg_match('/^content-disposition:/im', $head)) {
                    continue;
                }
                if (preg_match('/^content-type:\s*text\/html(?:\s*;|\s*$)/im', $head)) {
                    continue;
                }
                if (! preg_match('/^content-type:\s*text\/plain(?:\s*;|\s*$)/im', $head)) {
                    throw new RuntimeException('Unsupported part');
                }
                $plain[] = $this->decode('From: '.$sender."\n".$entity)['body'];
            }
            if (count($plain) !== 1) {
                throw new RuntimeException('Ambiguous plain text');
            }

            return ['sender' => $sender, 'body' => $plain[0]];
        }
        if (! preg_match('/^text\/plain(?:\s*;|$)/i', $type) || isset($headers['content-disposition'])) {
            throw new RuntimeException('Complex MIME requires review');
        }
        $encoding = strtolower(trim($headers['content-transfer-encoding'][0] ?? '7bit'));
        $body = match ($encoding) {
            'base64' => base64_decode($parts[1], true),
            'quoted-printable' => quoted_printable_decode($parts[1]),
            '7bit','8bit' => $parts[1],
            default => false,
        };
        if ($body === false) {
            throw new RuntimeException('Invalid encoding');
        }
        $charset = 'US-ASCII';
        if (preg_match('/charset\s*=\s*"?([a-zA-Z0-9_-]+)/i', $type, $m)) {
            $charset = strtoupper($m[1]);
        }
        if (! in_array($charset, ['US-ASCII', 'UTF-8', 'ISO-8859-1', 'WINDOWS-1252'], true) || ! mb_check_encoding($body, $charset)) {
            throw new RuntimeException('Unsupported charset');
        }
        $body = mb_convert_encoding($body, 'UTF-8', $charset);
        if (strlen($body) > 16000 || trim($body) === '' || str_contains($body, "\0")) {
            throw new RuntimeException('Body requires review');
        }

        return ['sender' => $sender, 'body' => $body];
    }
}
