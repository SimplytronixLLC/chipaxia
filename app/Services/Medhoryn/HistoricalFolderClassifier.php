<?php

namespace App\Services\Medhoryn;

final class HistoricalFolderClassifier
{
    public function classify(string $folder): string
    {
        $name = strtolower(trim($folder));
        if ($name === 'inbox') {
            return 'inbound';
        }
        if (in_array($name, ['sent', 'sent items', 'sent mail', 'inbox.sent', 'inbox/sent', 'inbox.sent items', 'inbox/sent items'], true)) {
            return 'outbound';
        }
        if (in_array($name, ['drafts', 'trash', 'junk', 'spam', 'deleted items', 'inbox.trash', 'inbox.drafts', 'inbox.spam', 'inbox.junk'], true)) {
            return 'excluded_review';
        }
        return 'direction_review';
    }
}
