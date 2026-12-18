<?php

use App\Models\Tenant;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

if (! is_file('/.dockerenv') || getenv('DB_DATABASE') !== 'queue_lab' || getenv('DB_HOST') !== '/tmp' || getenv('APP_ENV') !== 'testing') {
    exit(1);
}
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['nexvary.installed' => true, 'nexvary.phone_tenant' => Tenant::sole()->id]);
$kernel = app(Kernel::class);
$api = static function (string $path, array $data, string $token = '') use ($kernel) {
    $response = $kernel->handle(Request::create('https://localhost/api/mobile/v1/phone/'.$path,
        $path === 'calls' ? 'GET' : 'POST', server: [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => $token ? 'Bearer '.$token : '',
        ], content: json_encode($data, JSON_THROW_ON_ERROR)));
    if (! $response->isSuccessful()) {
        throw new RuntimeException($path.' failed with HTTP '.$response->getStatusCode());
    }

    return $response->getData(true);
};
$token = $api('login', ['number' => '109', 'password' => file_get_contents('/tmp/line')])['token'];
if ($argv[1] === 'history') {
    $calls = collect($api('calls', [], $token)['calls']);
    $total = '0';
    foreach ($calls->where('settlement', 'posted') as $call) {
        if (! preg_match('/^([0-9]+\.[0-9]{6}) USD$/D', $call['cost'], $m)) {
            exit(1);
        }
        $total = bcadd($total, $m[1], 6);
    }
    if ($calls->count() !== 6 || $calls->where('settlement', 'posted')->count() !== 3
        || $calls->where('settlement', 'nonbillable')->count() !== 3
        || bccomp($total, DB::table('invoices')->sole()->total, 6) !== 0) {
        exit(1);
    }
    echo "PASS line history agrees with draft\n";
} else {
    $private = $argv[1] === '1';
    $target = ['number' => '+201000000000', 'mode' => 'external', 'flexible' => true, 'privacy' => $private];
    $review = $api('preview', $target, $token);
    if ($review !== $api('preview', $target, $token) || ($review['privacy'] ?? false) !== $private
        || $review['estimate'] !== '0.600000 USD' || $review['dial'] !== '201000000000'
        || $review['route'] !== file_get_contents('/tmp/fs/route') || $review['id'] !== file_get_contents('/tmp/fs/gateway')) {
        exit(1);
    }
}
$api('logout', [], $token);
