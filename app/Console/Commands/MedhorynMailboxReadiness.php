<?php

namespace App\Console\Commands;

use App\Services\Medhoryn\MailboxReadiness;
use Illuminate\Console\Command;

final class MedhorynMailboxReadiness extends Command
{
    protected $signature = 'medhoryn:mailbox-readiness';

    protected $description = 'Check historical mailbox prerequisites without connecting or revealing credentials';

    public function handle(MailboxReadiness $readiness): int
    {
        foreach ($readiness->checks() as $name => $ready) {
            $this->line($name.': '.($ready ? 'ready' : 'not ready'));
        }

        return self::SUCCESS;
    }
}
