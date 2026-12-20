<?php

use App\Services\PBX\FaxTransmitDocument;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;

if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing' || ! is_executable('/usr/bin/gs')) {
    exit(1);
}
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['nexvary.freeswitch.fax_pdf_renderer' => '/usr/bin/gs']);
$pdf = new UploadedFile($argv[1], 'synthetic.pdf', 'application/pdf', null, true);
if (app(FaxTransmitDocument::class)->convert($pdf, $argv[2]) !== 2) {
    throw new RuntimeException('Expected two rendered pages');
}
