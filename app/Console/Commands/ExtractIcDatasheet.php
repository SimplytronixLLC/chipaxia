<?php

namespace App\Console\Commands;

use App\Models\Part;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;

class ExtractIcDatasheet extends Command
{
    protected $signature = 'chipaxia:extract-ic-datasheet {part : Exact MPN} {--force : Refresh cached PDF and text} {--url= : Alternative trusted datasheet URL for this extraction}';

    protected $description = 'Extract page-separated datasheet text from an existing catalog URL without modifying specifications';

    private const MAX_BYTES = 20 * 1024 * 1024;

    private const HOSTS = ['www.mouser.com', 'mouser.com', 'www.infineon.com', 'infineon.com', 'www.infineon.cn', 'www.ti.com', 'ti.com', 'www.st.com', 'st.com', 'www.analog.com', 'analog.com', 'ww1.microchip.com', 'www.microchip.com', 'assets.nexperia.com', 'www.nxp.com', 'www.onsemi.com', 'www.renesas.com', 'media.digikey.com', 'www.digikey.com'];

    public function handle(): int
    {
        $parts = Part::where('part_number', $this->argument('part'))->limit(2)->get();
        if ($parts->count() !== 1) {
            $this->error('Original MPN missing or ambiguous.');

            return self::FAILURE;
        }
        $part = $parts->first();
        $url = trim((string) ($this->option('url') ?: $part->datasheet_url));
        $parsed = parse_url($url);
        if (! $parsed || ($parsed['scheme'] ?? '') !== 'https'
            || ! in_array(strtolower($parsed['host'] ?? ''), self::HOSTS, true)
            || isset($parsed['user']) || isset($parsed['pass']) || isset($parsed['port'])) {
            $this->error('Missing or unsupported datasheet URL. HTTPS trusted hosts only.');

            return self::FAILURE;
        }
        $this->line('Datasheet source host: '.($parsed['host'] ?? ''));
        $key = hash('sha256', $url);
        $dir = storage_path('app/private/ic-datasheets/'.$key);
        $probe = new Process([(string) config('harvest.pdftotext', 'pdftotext'), '-v']);
        try {
            $probe->setTimeout(10);
            $probe->mustRun();
        } catch (\Throwable) {
            $this->error('Poppler pdftotext is unavailable. Check PDFTOTEXT_PATH and Windows PATH.');

            return self::FAILURE;
        }
        try {
            return Cache::lock('ic-datasheet:'.$key, 180)->block(5, function () use ($dir, $url, $part) {
                if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
                    throw new \RuntimeException('Cannot create cache directory.');
                }
                $pdf = $dir.'/source.pdf';
                $txt = $dir.'/layout.txt';
                $tmp = $dir.'/download.tmp';
                if ($this->option('force') || ! is_file($pdf)) {
                    try {
                        $response = Http::timeout(45)->connectTimeout(10)->retry(2, 1500, fn ($exception) => $exception instanceof ConnectionException, throw: false)->withOptions([
                            'allow_redirects' => false,
                            'sink' => $tmp,
                            'progress' => function ($total, $downloaded) {
                                if ($total > self::MAX_BYTES || $downloaded > self::MAX_BYTES) {
                                    throw new \RuntimeException('PDF size limit exceeded.');
                                }
                            },
                        ])->get($url);
                        $this->line('Datasheet HTTP status: '.$response->status());
                        if ($response->redirect()) {
                            throw new \RuntimeException('Datasheet URL redirects; redirects are currently disabled.');
                        }
                        if (! $response->successful()) {
                            throw new \RuntimeException('Datasheet server returned HTTP '.$response->status());
                        }
                        if (! is_file($tmp) || filesize($tmp) > self::MAX_BYTES
                            || file_get_contents($tmp, false, null, 0, 5) !== '%PDF-') {
                            throw new \RuntimeException('URL did not return an accepted PDF.');
                        }
                        if (! rename($tmp, $pdf)) {
                            throw new \RuntimeException('Cannot store PDF.');
                        }
                        if (is_file($txt)) {
                            unlink($txt);
                        }
                    } finally {
                        if (is_file($tmp)) {
                            unlink($tmp);
                        }
                    }
                }
                if (! is_file($txt)) {
                    $this->line('PDF available locally; starting Poppler extraction.');
                    $process = new Process([(string) config('harvest.pdftotext', 'pdftotext'), '-layout', '-enc', 'UTF-8', '-f', '1', '-l', '100', $pdf, $txt.'.tmp']);
                    $process->setTimeout(60);
                    try {
                        $process->run();
                        if (! $process->isSuccessful()) {
                            throw new \RuntimeException('Poppler extraction failed with exit code '.$process->getExitCode().'.');
                        }
                        if (! is_file($txt.'.tmp') || filesize($txt.'.tmp') > 10 * 1024 * 1024) {
                            throw new \RuntimeException('Text extraction limit exceeded.');
                        }
                        if (! rename($txt.'.tmp', $txt)) {
                            throw new \RuntimeException('Cannot store text.');
                        }
                    } finally {
                        if (is_file($txt.'.tmp')) {
                            unlink($txt.'.tmp');
                        }
                    }
                }
                $text = file_get_contents($txt);
                if ($text === false) {
                    throw new \RuntimeException('Cannot read extracted text.');
                }
                $pages = array_values(array_filter(explode("\f", $text), fn ($page) => trim($page) !== ''));
                $manifest = ['part_id' => $part->id, 'mpn' => $part->part_number, 'manufacturer' => $part->manufacturer, 'source_url' => $url, 'pdf_sha256' => hash_file('sha256', $pdf), 'text_sha256' => hash_file('sha256', $txt), 'nonempty_pages' => count($pages), 'page_limit' => 100, 'checked_at' => now()->toIso8601String()];
                file_put_contents($dir.'/part-'.$part->id.'.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
                $this->info('PDF cached; nonempty extracted pages: '.count($pages));
                $this->line('Cache: '.$dir);
                $this->comment('Extraction only; document identity and technical values are not verified. No specifications changed.');

                return $pages ? self::SUCCESS : self::FAILURE;
            });
        } catch (ConnectionException $e) {
            $message = $e->getMessage();
            preg_match('/cURL error (\d+)/i', $message, $matches);
            $code = (int) ($matches[1] ?? 0);
            $reason = match ($code) {
                6 => 'DNS resolution failed',
                7 => 'Connection refused or unreachable',
                28 => 'Connection or transfer timed out',
                35 => 'TLS handshake failed',
                51, 60, 77 => 'TLS certificate or CA bundle verification failed',
                56 => 'Network receive failure',
                default => 'Connection failure; inspect local PHP network configuration',
            };
            $this->error('Datasheet connection failed: '.$reason.' (cURL code '.$code.'). Host: '.parse_url($url, PHP_URL_HOST));

            return self::FAILURE;
        } catch (\Throwable $e) {
            $this->error('Datasheet extraction failed: '.($e instanceof \RuntimeException && ! $e instanceof \Symfony\Component\Process\Exception\RuntimeException ? $e->getMessage() : get_class($e)));

            return self::FAILURE;
        }
    }
}
