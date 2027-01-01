<?php

namespace App\Services\Medhoryn;

use RuntimeException;
use Symfony\Component\Process\Process;

final class LocalPdfTextExtractor
{
    public function __construct(private PdfExtractionReadiness $readiness) {}

    public function extract(string $path, int $firstPage = 1, int $pageCount = 20): string
    {
        if (! config('medhoryn.pdf_extraction_enabled') || ! $this->readiness->check()['ready']) {
            throw new RuntimeException('Local PDF extraction unavailable.');
        }
        if ($firstPage < 1 || $firstPage > 10000 || $pageCount < 1 || $pageCount > 20) {
            throw new RuntimeException('Invalid PDF page window.');
        }
        $size = filesize($path);
        if ($size === false || $size > 8388608 || file_get_contents($path, false, null, 0, 5) !== '%PDF-') {
            throw new RuntimeException('Invalid or oversized PDF.');
        }
        $process = new Process([(string) config('medhoryn.pdf_binary'), '-f', (string) $firstPage, '-l', (string) ($firstPage + $pageCount - 1), '-layout', '-enc', 'UTF-8', $path, '-']);
        $process->setTimeout(20);
        $text = '';
        $overflow = false;
        $process->start();
        foreach ($process as $type => $chunk) {
            if ($type === Process::OUT) {
                if (strlen($text) + strlen($chunk) > 262144) {
                    $overflow = true;
                    $process->stop(0);
                    break;
                }
                $text .= $chunk;
            }
            $process->clearOutput();
            $process->clearErrorOutput();
        }
        if ($overflow || ! $process->isSuccessful()) {
            throw new RuntimeException('PDF extraction failed or exceeded output limit.');
        }
        return trim($text);
    }
}
