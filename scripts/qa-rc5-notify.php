<?php

use App\Models\BillingAccount;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\BillingLedger;
use App\Services\Mobile\ManagementScope;
use App\Services\Notifications\DeviceOutbox;
use App\Services\Notifications\NotifyAdapter;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
function check5($ok, $msg)
{
    if (! $ok) {
        throw new RuntimeException($msg);
    }
    echo "PASS $msg\n";
}
$url = config('notify.url');
check5(app()->environment('testing') && config('notify.enabled') && config('notify.environment') === 'testing'
    && $url === 'http://127.0.0.1:8082' && DB::connection()->getDatabaseName() === 'cx_rc5_test', 'isolated configuration');
config(['nexvary.installed' => true]);
$create = fn () => User::factory()->withAuthenticator()->create(['tenant_id' => Tenant::factory()->create()->id])
    ->assignRole(Role::findOrCreate('admin', 'web'));
$user = $create();
$other = $create();
$tenant = $user->tenant_id;
$out = app(DeviceOutbox::class);
$api = app(NotifyAdapter::class);
$subscribe = function ($user) use ($out, $api) {
    $scopes = [ManagementScope::Billing, ManagementScope::Voicemail, ManagementScope::Fax];
    $token = $user->createToken('lab', ['mobile', ...array_map(fn ($s) => $s->ability(), $scopes)], now()->addHour())->accessToken;
    foreach ($scopes as $s) {
        $out->transition($user->withAccessToken($token), $s, 'subscribe', null);
    }
    $recipient = $api->recipient((object) ['tenant_id' => $user->tenant_id, 'user_id' => $user->id, 'token_id' => $token->id]);
    $p = new Process(['/tmp/notify5', 'device', (string) config('notify.app_id'), $recipient]);
    check5($p->run() === 0, 'register synthetic receiver');
    $fields = preg_split('/\s+/', trim($p->getOutput()));

    return [$token, end($fields)];
};
[$device,$key] = $subscribe($user);
[$foreign,$otherKey] = $subscribe($other);
[$old,$oldKey] = $subscribe($user);
[$logout,$logoutKey] = $subscribe($user);
$wallet = BillingAccount::create(['tenant_id' => $tenant, 'name' => 'Lab', 'type' => 'prepaid', 'currency' => 'GBP', 'balance' => '10', 'enabled' => true]);
check5(Artisan::call('nexvary:billing:alerts', ['tenant' => $tenant, 'account' => $wallet->id, 'currency' => 'GBP', 'low' => '5', 'hourly' => 'off']) === 0, 'threshold');
$post = fn ($delta) => app(BillingLedger::class)->postAdjustment($wallet, (string) Str::uuid(), $user->id, $delta, 'Lab');
$work = fn () => Artisan::call('nexvary:notify:deliver');
$events = fn () => DB::table('device_outbox as o')->join('device_subscriptions as d', 'o.subscription_id', '=', 'd.id')->where('d.token_id', $device->id);
DB::beginTransaction();
$post('-5');
check5($events()->count() === 1 && $work() === 1, 'no uncommitted delivery');
DB::rollBack();
$wallet->refresh();
check5(! $events()->exists(), 'rollback');
$post('-5');
$out->revokeInstallation($user, $old->id);
$logout->delete();
config(['notify.url' => 'http://127.0.0.1:1']);
$work();
check5($events()->where('notify_state', 'QUEUED')->where('notify_attempts', 1)->exists(), 'offline retry');
config(['notify.url' => $url]);
Carbon::setTestNow(now()->addSeconds(35));
$work();
$event = $events()->first();
check5($event->notify_state === 'EVENT_ACCEPTED' && $event->notify_attempts === 2, 'accepted after recovery');
check5($event->notify_id === $api->send($event), 'remote idempotency');
$base = $url.'/api/v1/notifications';
$list = function ($bearer) use ($base) {
    $r = Http::withToken($bearer)->withoutRedirecting()->get($base);
    if (! $r->ok() || ! is_array($r->json())) {
        throw new RuntimeException('inbox '.$r->status());
    }

    return $r->json();
};
$wait = function ($n) use ($list, $key) {
    for ($i = 0; $i < 40; $i++) {
        $rows = $list($key);
        if (count($rows) === $n) {
            return $rows;
        }
        usleep(250000);
    }
    throw new RuntimeException('inbox count '.count($rows));
};
$row = $wait(1)[0];
check5($row['id'] === $event->notify_id && ! $row['ack'] && ! $row['seen'], 'local provider inbox');
$path = $base.'/'.$row['id'];
Http::withToken($otherKey)->post($path.'/ack');
check5(! $list($key)[0]['ack'], 'foreign acknowledgement denied');
foreach (['ack' => 'ack', 'read' => 'seen'] as $action => $field) {
    check5(Http::withToken($key)->post($path.'/'.$action)->successful() && $list($key)[0][$field], $action);
}
foreach (['5', '-5', '-5'] as $delta) {
    $post($delta);
    $work();
}
foreach (['voicemail_new', 'fax_received', 'fax_delivered', 'fax_failed', 'fax_partial'] as $kind) {
    $source = (string) Str::uuid();
    for ($i = 0; $i < 2; $i++) {
        $out->publish($tenant, $user->id, $kind, $source);
    }
}
$work();
$types = array_column($wait(9), 'kind');
$expected = [...array_values(NotifyAdapter::TYPES), 'billing.balance.low'];
sort($types);
sort($expected);
check5($types === $expected,'restored, second crossing, exhausted and media outbox types');
check5(! $list($otherKey) && ! $list($oldKey) && ! $list($logoutKey),'tenant, revoked installation and logged-out token isolation');
