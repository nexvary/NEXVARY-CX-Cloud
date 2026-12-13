<?php

namespace App\Services\PBX;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class FaxTransmitDocument
{
    private const MAX_PAGES = 50;
    private const MAX_BYTES = 24 * 1024 * 1024;

    public function available(): bool
    {
        return $this->renderer() !== null;
    }

    public function convert(UploadedFile $pdf, string $output): int
    {
        $source = $pdf->getRealPath();
        if (!$source || $pdf->getSize() > 4 * 1024 * 1024 || @file_get_contents($source, length: 5) !== '%PDF-') {
            throw ValidationException::withMessages(['document' => __('fax.invalid_pdf')]);
        }
        $renderer = $this->renderer();
        abort_unless($renderer !== null, 503, __('fax.outbox_unavailable'));

        try {
            $result = Process::timeout(45)->quietly()->run([
                $renderer, '-dSAFER', '-dBATCH', '-dNOPAUSE', '-dQUIET', '-dFIXEDMEDIA', '-dPDFFitPage', '-sPAPERSIZE=letter',
                '-dAdjustWidth=1', '-dLastPage='.(self::MAX_PAGES + 1), '-r204x196', '-sDEVICE=tiffg3',
                '-sOutputFile='.$output, '-f', $source,
            ]);
        } catch (RuntimeException) {
            abort(503, __('fax.outbox_unavailable'));
        }

        clearstatcache(true, $output);
        $pages = $result->successful() ? $this->pageCount($output) : null;
        if ($pages === null) {
            throw ValidationException::withMessages(['document' => __('fax.invalid_pdf')]);
        }

        return $pages;
    }

    private function renderer(): ?string
    {
        $path = config('nexvary.freeswitch.fax_pdf_renderer');

        return is_string($path) && preg_match('~\A(?:/[A-Za-z0-9_][A-Za-z0-9_.-]*)+\z~D', $path)
            && basename($path) === 'gs' && is_file($path) && is_executable($path) ? $path : null;
    }

    private function pageCount(string $path): ?int
    {
        $size = @filesize($path);
        if ($size === false || $size < 14 || $size > self::MAX_BYTES || !($handle = @fopen($path, 'rb'))) {
            return null;
        }

        try {
            $header = fread($handle, 8);
            if (!in_array(substr($header, 0, 4), ["II*\0", "MM\0*"], true)) {
                return null;
            }

            $little = str_starts_with($header, 'II');
            $u16 = $little ? 'v' : 'n';
            $u32 = $little ? 'V' : 'N';
            $next = unpack($u32, substr($header, 4))[1];
            $seen = [];
            while ($next !== 0) {
                if ($next < 8 || $next > $size - 6 || isset($seen[$next]) || count($seen) === self::MAX_PAGES) {
                    return null;
                }
                $seen[$next] = true;
                if (fseek($handle, $next) !== 0) {
                    return null;
                }
                $count = fread($handle, 2);
                if (strlen($count) !== 2) {
                    return null;
                }
                $end = $next + 2 + 12 * unpack($u16, $count)[1];
                if ($end > $size - 4 || fseek($handle, $end) !== 0) {
                    return null;
                }
                $pointer = fread($handle, 4);
                if (strlen($pointer) !== 4) {
                    return null;
                }
                $next = unpack($u32, $pointer)[1];
            }

            return $seen === [] ? null : count($seen);
        } finally {
            fclose($handle);
        }
    }
}
