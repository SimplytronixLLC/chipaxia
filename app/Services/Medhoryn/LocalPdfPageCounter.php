<?php

namespace App\Services\Medhoryn;

use RuntimeException;
use Symfony\Component\Process\Process;

final class LocalPdfPageCounter
{
    public function count(string $path): int
    {
        $binary = config('medhoryn.pdfinfo_binary', '/usr/bin/pdfinfo');
        if (! config('medhoryn.pdf_extraction_enabled') || ! is_string($binary) || ! str_starts_with($binary, '/') || ! is_executable($binary) || ! function_exists('proc_open')) {
            throw new RuntimeException('PDF page count unavailable.');
        }
        $size = filesize($path);
        if ($size === false || $size > 8388608 || file_get_contents($path, false, null, 0, 5) !== '%PDF-') {
            throw new RuntimeException('Invalid PDF.');
        }
        $process = new Process([$binary, $path], null, ['LC_ALL' => 'C']);
        $process->setTimeout(10);
        $output = '';
        $process->start();
        foreach ($process as $type => $chunk) {
            if ($type === Process::OUT) {
                if (strlen($output) + strlen($chunk) > 65536) {
                    $process->stop(0);
                    throw new RuntimeException('PDF metadata exceeds limit.');
                }
                $output .= $chunk;
            }
            $process->clearOutput();
            $process->clearErrorOutput();
        }
        if (! $process->isSuccessful() || preg_match('/^Pages:\s+([0-9]+)\s*$/m', $output, $match) !== 1 || (int) $match[1] < 1 || (int) $match[1] > 10000) {
            throw new RuntimeException('Unsupported PDF page count.');
        }
        return (int) $match[1];
    }
}
