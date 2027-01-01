<?php

namespace App\Services\Medhoryn;

final class PdfExtractionReadiness
{
    /** @return array{process_available: bool, binary_available: bool, ready: bool} */
    public function check(): array
    {
        $binary = config('medhoryn.pdf_binary', '/usr/bin/pdftotext');
        $process = function_exists('proc_open') && function_exists('proc_get_status') && function_exists('proc_close');
        $available = is_string($binary) && str_starts_with($binary, '/') && is_file($binary) && is_executable($binary);
        return ['process_available' => $process, 'binary_available' => $available, 'ready' => $process && $available];
    }
}
