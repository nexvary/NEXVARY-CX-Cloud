<?php

use App\Services\Identity\Registry;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;

if (PHP_SAPI !== 'cli' || !in_array($argc,[2,3],true)) {
    exit(2);
}
try {
    require __DIR__.'/../vendor/autoload.php';
    $app = require __DIR__.'/../bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    if (!Str::isUuid($argv[1])) {
        exit(2);
    }
    $anchor = null;
    if ($argc === 3) {
        if (!is_file($argv[2]) || filesize($argv[2]) > 512) {
            exit(2);
        }
        $anchor = json_decode(file_get_contents($argv[2]),true,4,JSON_THROW_ON_ERROR);
        if (!is_array($anchor)) {
            exit(2);
        }
    }
    echo json_encode(Registry::checkpoint($argv[1],$anchor), JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable) {
    fwrite(STDERR,"Checkpoint verification failed.\n");
    exit(1);
}
