<?php

namespace App\Services\PBX;

use Illuminate\Support\Facades\Process;
use RuntimeException;

class FaxPdf
{
    private const MAX_BYTES = 32 * 1024 * 1024;

    public function available(): bool
    {
        return $this->binary() !== null;
    }

    public function convert(string $tiff): string
    {
        $binary = $this->binary();
        abort_unless($binary !== null, 503, __('fax.pdf_unavailable'));
        $output = tempnam(sys_get_temp_dir(), 'nexvary-fax-pdf-');
        abort_unless(is_string($output), 503, __('fax.pdf_unavailable'));

        $usable = false;
        try {
            try {
                $result = Process::timeout(30)->quietly()->run([$binary, '-o', $output, $tiff]);
            } catch (RuntimeException) {
                abort(503, __('fax.pdf_unavailable'));
            }
            clearstatcache(true, $output);
            $bytes = @filesize($output);
            $usable = $result->successful() && $bytes !== false && $bytes > 5 && $bytes <= self::MAX_BYTES
                && @file_get_contents($output, length: 5) === '%PDF-' && chmod($output, 0600);
            abort_unless($usable, 503, __('fax.pdf_unavailable'));

            return $output;
        } finally {
            if (!$usable) {
                @unlink($output);
            }
        }
    }

    private function binary(): ?string
    {
        $path = config('nexvary.freeswitch.fax_pdf_binary');

        return is_string($path) && preg_match('~\A(?:/[A-Za-z0-9_][A-Za-z0-9_.-]*)+\z~D', $path)
            && basename($path) === 'tiff2pdf' && is_file($path) && is_executable($path) ? $path : null;
    }
}
