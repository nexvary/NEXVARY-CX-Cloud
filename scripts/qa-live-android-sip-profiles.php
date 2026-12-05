<?php

use App\Models\SipProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PBX\DialplanRuleService;
use App\Services\PBX\ExtensionService;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use App\Services\PBX\SipProfileService;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$stage = 'environment';
set_exception_handler(static function (Throwable $failure) use (&$stage): never {
    fprintf(STDERR, "Android SIP profile fixture failed at %s.\n", $stage);
    exit(1);
});
abort_unless($app->environment('ci', 'testing'), 403);

[, $operation] = $argv;
$stage = 'synthetic principals';
$tenants = [];
foreach (['a', 'b'] as $site) {
    $slug = 'ci-sip-profile-'.$site;
    $tenants[$site] = $operation === 'setup'
        ? Tenant::create(['slug' => $slug, 'name' => 'Synthetic SIP profile '.$site, 'status' => 'active'])
        : Tenant::where('slug', $slug)->sole();
}
$email = static fn (string $site) => "android-sip-profile-{$site}@example.test";
if ($operation === 'setup') {
    $grants = [];
    foreach ($tenants as $site => $tenant) {
        $stage = "synthetic endpoints for tenant {$site}";
        $password = getenv('QA_PROFILE_SIP_PASS_'.strtoupper($site));
        abort_unless(is_string($password) && preg_match('/\A[[:xdigit:]]{32}\z/', $password), 403);
        $actor = User::create([
            'tenant_id' => $tenant->id, 'name' => 'Synthetic Android SIP profile administrator', 'email' => $email($site),
            'password' => Hash::make(bin2hex(random_bytes(24))), 'mfa_enabled' => true, 'active' => true,
        ]);
        $actor->assignRole(Role::findOrCreate('admin', 'web'));
        auth()->setUser($actor);
        $app->make(ExtensionService::class)->create([
            'number' => '7871', 'description' => 'Synthetic SIP profile caller', 'sip_password' => $password,
        ]);
        $app->make(DialplanRuleService::class)->create([
            'tenant_id' => $tenant->id,
            'name' => 'Synthetic SIP profile echo',
            'priority' => 100,
            'continue' => false,
            'enabled' => true,
            'conditions' => [['field' => 'destination_number', 'expression' => '^7872$']],
            'actions' => [['application' => 'answer'], ['application' => 'echo']],
        ], $tenant->sipDomain());
        $grants[] = $actor->createToken('ci-profile-pair', ['mobile.pair', 'mobile.pair.sip-profiles'], now()->addMinutes(12))->plainTextToken;
    }
    printf("NX_ANDROID_FIXTURE %s %s\n", ...$grants);
    exit;
}

$stage = $operation;
$query = static fn (string $site) => SipProfile::forTenant($tenants[$site]->id)->where('name', 'Android SIP acceptance');
$actor = static fn (string $site) => User::where('tenant_id', $tenants[$site]->id)->where('email', $email($site))->sole();
$writer = $app->make(FusionPbxConfigService::class);
$service = $app->make(SipProfileService::class);
$profile = $query('a')->sole();
$port = 15674;

if ($operation === 'verify') {
    $site = $argv[2];
    $expectedPort = filter_var($argv[3], FILTER_VALIDATE_INT);
    $current = $query($site)->sole();
    $snapshot = $writer->snapshotSipProfile($current);
    $status = $service->getStatus($current);
    if (!in_array($expectedPort, [15673, 15674, 15682], true) || $current->sip_port !== $expectedPort
        || !$current->enabled || $current->type !== 'internal' || $current->codecs !== ['PCMU']
        || $snapshot === null || !str_contains($snapshot, 'name="sip-port" value="'.$expectedPort.'"')
        || !$status['running'] || !($status['listener_matches'] ?? false)
        || SipProfile::forTenant($tenants[$site]->id)->where('name', 'Android SIP lifecycle')->exists()) {
        throw new RuntimeException('Saved profile, managed XML or observed listener did not match.');
    }
    if (isset($argv[4]) && !hash_equals($argv[4], hash('sha256', $snapshot))) {
        throw new RuntimeException('The last valid profile XML changed.');
    }
    printf("%s %s\n", $writer->sipProfileName($current), hash('sha256', $snapshot));
    exit;
}

if ($operation === 'pending') {
    $pending = $writer->readPendingSipProfileOperation();
    $candidate = $writer->snapshotSipProfile($profile);
    $status = $service->getStatus($profile);
    if ($pending === null || $pending['profile_id'] !== $profile->id
        || $pending['previous_id'] !== $profile->getRawOriginal('pbx_operation_id')
        || !$pending['was_running'] || !$pending['runtime_changed']
        || $pending['snapshot'] === null || !hash_equals($argv[2], hash('sha256', $pending['snapshot']))
        || $profile->sip_port !== 15673 || $candidate === null || !str_contains($candidate, 'name="sip-port" value="'.$port.'"')
        || !$status['running'] || ($status['listener_matches'] ?? null) !== false) {
        throw new RuntimeException('The terminated worker did not leave a live candidate and the last committed settings.');
    }
    echo "The interrupted candidate was live and the database still held the last valid settings.\n";
    exit;
}

if (!in_array($operation, ['deny-tenant', 'interrupt', 'blocked', 'retry'], true)) {
    throw new InvalidArgumentException('Unexpected SIP profile fixture operation.');
}

$payload = ['name' => $profile->name, 'type' => $profile->type, 'sip_port' => $port];
$token = $actor($operation === 'deny-tenant' ? 'b' : 'a')
    ->createToken('ci-sip-profile-change', ['mobile', 'mobile.sip-profiles.manage'], now()->addMinutes(2));
try {
    $request = Request::create("/api/mobile/v1/sip-profiles/{$profile->id}", 'PATCH', $payload,
        server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token->plainTextToken]);
    $before = $profile->toArray();
    $xml = $writer->snapshotSipProfile($profile);
    if ($operation === 'interrupt') {
        abort_unless(function_exists('posix_kill') && $profile->sip_port === 15673, 503);
        // Only this disposable CLI worker exits, after the real switch reports the new listener.
        $switch = new class(
            config('nexvary.freeswitch.host'), (int) config('nexvary.freeswitch.esl_port'),
            config('nexvary.freeswitch.esl_password'), $writer->sipProfileName($profile), $port,
        ) extends FreeSwitchService {
            public function __construct(string $host, int $eslPort, string $password,
                private readonly string $profileName, private readonly int $candidatePort)
            {
                parent::__construct($host, $eslPort, $password);
            }

            public function api(string $command): string|false
            {
                $reply = parent::api($command);
                if ($command === 'sofia xmlstatus profile '.$this->profileName && is_string($reply)) {
                    $profile = simplexml_load_string($reply, options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
                    if ($profile !== false && preg_match('/:'.$this->candidatePort.'(?:[;?]|$)/D',
                        (string) $profile->{'profile-info'}->{'bind-url'})) {
                        fwrite(STDOUT, "Candidate listener observed before worker interruption.\n");
                        fflush(STDOUT);
                        posix_kill(getmypid(), 9);
                    }
                }

                return $reply;
            }
        };
        $app->instance(SipProfileService::class, new SipProfileService($switch, $writer));
    }

    $result = $app->make(Kernel::class)->handle($request);
    $expected = match ($operation) {
        'deny-tenant' => 404,
        'blocked' => 503,
        'retry' => 200,
        default => null,
    };
    if ($expected === null) {
        fprintf(STDERR, "The isolated worker returned HTTP %d before interruption.\n", $result->getStatusCode());
        exit(1);
    }
    if ($result->getStatusCode() !== $expected) {
        fprintf(STDERR, "SIP profile operation returned HTTP %d (expected %d).\n", $result->getStatusCode(), $expected);
        exit(1);
    }
    if ($operation === 'deny-tenant' || $operation === 'blocked') {
        if ($before !== $query('a')->sole()->toArray() || $xml !== $writer->snapshotSipProfile($profile)) {
            throw new RuntimeException('A refused edit changed the profile row or switch XML.');
        }
        printf("Refused SIP profile edit (%s, HTTP %d) preserved the saved profile and switch XML.\n", $operation, $expected);
    }
    if ($operation === 'retry' && $writer->hasPendingSipProfileOperation()) {
        throw new RuntimeException('The successful retry left a pending operation.');
    }
} finally {
    $token->accessToken->delete();
}
