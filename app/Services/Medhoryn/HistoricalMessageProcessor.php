<?php

namespace App\Services\Medhoryn;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final class HistoricalMessageProcessor
{
    public function __construct(
        private HistoricalHeaderParser $parser,
        private HistoricalContactRecovery $recovery,
        private HistoricalMessageRecorder $recorder,
    ) {}

    public function process(string $source, string $header, string $body, string $direction): int
    {
        $fields = $this->parser->parse($header);
        $addresses = $this->parser->addresses($fields[$direction === 'inbound' ? 'from' : 'to'] ?? '');
        $date = null;
        if (isset($fields['date'])) {
            try {
                $date = new DateTimeImmutable($fields['date']);
            } catch (\Exception) {
                // Missing or malformed dates are not invented.
            }
        }
        $subject = $fields['subject'] ?? '';
        $encoding = strtolower($fields['content-transfer-encoding'] ?? '');
        if ($encoding === 'base64') {
            $body = base64_decode($body, true) ?: '';
        } elseif ($encoding === 'quoted-printable') {
            $body = quoted_printable_decode($body);
        }
        $body = substr(strip_tags($body), 0, 65536);
        $identity = $fields['message-id'] ?? $source;

        return DB::transaction(function () use ($addresses, $identity, $direction, $subject, $body, $date) {
            $count = 0;
            foreach ($addresses as $email) {
                $id = $this->recovery->recover($email);
                if ($id !== null && $this->recorder->record($id, $identity, $direction, $subject, $body, $date)) {
                    $count++;
                }
            }

            return $count;
        });
    }
}
