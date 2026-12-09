<?php

namespace App\Console\Commands\PBX;

use App\Http\Controllers\Webhooks\FreeSwitchCdrController;
use App\Services\PBX\PbxMode;
use Illuminate\Console\Command;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class RetryManagedCdr extends Command
{
    protected $signature = 'nexvary:pbx:retry-managed-cdr';

    protected $description = 'Retry completed FreeSWITCH reporting files from the private managed spool';

    private const SPOOL = '/var/spool/nexvary-cx-cdr';

    public function handle(FreeSwitchCdrController $receiver): int
    {
        if (!PbxMode::fusionPbx() || !is_dir(self::SPOOL)) {
            return self::SUCCESS;
        }

        $files = [];
        $now = time();
        foreach (new \FilesystemIterator(self::SPOOL, \FilesystemIterator::SKIP_DOTS) as $entry) {
            if ($entry->isLink() || !$entry->isFile()
                || !preg_match('/\A(?:a_)?[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\.cdr\.xml\z/D', $entry->getFilename())) {
                continue;
            }
            $modified = $entry->getMTime();
            if ($modified <= $now - 5) {
                $files[$entry->getPathname()] = $modified;
            }
        }
        asort($files, SORT_NUMERIC);
        foreach (array_slice(array_keys($files), 0, 100) as $file) {
            $data = @file_get_contents($file, false, null, 0, 1048577);
            if ($data === false) {
                continue;
            }
            try {
                $receiver->replay($data);
                @unlink($file);
            } catch (HttpExceptionInterface $error) {
                if (in_array($error->getStatusCode(), [400, 413, 422], true)) {
                    // Keep malformed records for an authorized inspection.
                    @rename($file, self::SPOOL.'/rejected/'.basename($file));
                } else {
                    @touch($file);
                }
            } catch (Throwable) {
                // A transient dependency failure must not lose a call or expose its CDR.
                @touch($file);
            }
        }

        return self::SUCCESS;
    }
}
