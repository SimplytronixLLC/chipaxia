<?php

namespace App\Console\Commands;

use App\Services\Medhoryn\ReadOnlyMailbox;
use Illuminate\Console\Command;

final class MedhorynListMailboxFolders extends Command
{
    protected $signature = 'medhoryn:list-mailbox-folders {mailbox}';
    protected $description = 'List historical mailbox folders for authorized scan planning';

    public function handle(ReadOnlyMailbox $reader): int
    {
        try {
            $folders = $reader->folders((string) $this->argument('mailbox'));
            $this->table(['Folder', 'Selectable', 'Supported'], array_map(
                static fn (array $folder): array => [
                    preg_replace('/[[:cntrl:]]/', '', $folder['folder']),
                    $folder['selectable'] ? 'Yes' : 'No',
                    $folder['supported'] ? 'Yes' : 'Review required',
                ],
                $folders,
            ));
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Folder discovery failed; review mailbox configuration.');
            return self::FAILURE;
        }
    }
}
