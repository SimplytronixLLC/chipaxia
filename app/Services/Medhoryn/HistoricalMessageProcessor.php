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
        private HistoricalMimeParser $mime,
        private HistoricalAttachmentInventory $inventory,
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
        $parsed = $this->mime->parse($header, $body);
        $body = $parsed['text'];
        $identity = $fields['message-id'] ?? $source;

        return DB::transaction(function () use ($addresses, $identity, $direction, $subject, $body, $date, $parsed) {
            $count = 0;
            foreach ($addresses as $email) {
                $id = $this->recovery->recover($email);
                if ($id !== null && $direction === 'inbound' && $date !== null) {
                    app(ReplyReviewQueue::class)->stage($id, $identity, $subject.' '.$body, $date);
                }
                if ($id !== null && $this->recorder->record($id, $identity, $direction, $subject, $body, $date)) {
                    $this->inventory->record($id, $identity, $parsed['attachments']);
                    $count++;
                }
            }

            return $count;
        });
    }
}
