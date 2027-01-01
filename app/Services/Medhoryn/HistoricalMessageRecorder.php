<?php

namespace App\Services\Medhoryn;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class HistoricalMessageRecorder
{
    public function __construct(private HistoricalMessageClassifier $classifier) {}

    public function record(int $contactId, string $source, string $direction, string $subject, string $body, ?DateTimeInterface $date): bool
    {
        if (! config('medhoryn.enabled') || ! config('medhoryn.historical_sync')) {
            return false;
        }
        if ($source === '' || ! in_array($direction, ['inbound', 'outbound'], true)) {
            throw new InvalidArgumentException('Invalid historical message identity.');
        }

        return DB::table('medhoryn_mail_history')->insertOrIgnore([
            'contact_id' => $contactId,
            'fingerprint' => hash('sha256', $contactId.':'.$source),
            'direction' => $direction,
            'classification' => $this->classifier->classify($subject, $body),
            'occurred_at' => $date,
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }
}
