<?php

if (PHP_SAPI !== "cli-server" || getenv("CX_MANAGED_WEB_LAB") !== "ephemeral" || !is_file("/.dockerenv")
    || ($_SERVER["REMOTE_ADDR"] ?? "") !== "127.0.0.1" || ($_SERVER["REQUEST_URI"] ?? "") !== "/") {
    http_response_code(404);
    exit;
}

require '/work/installer/fusionpbx/SofiaCredentialEnvelope.php';
use Nexvary\ManagedFusionPbx\SofiaCredentialEnvelope;
$db = new PDO('pgsql:host=/tmp;port=55791;dbname=fusionpbx', 'postgres');
$key = SofiaCredentialEnvelope::key('/etc/nexvary/fusionpbx-sofia.key', SODIUM_CRYPTO_BOX_KEYPAIRBYTES);
foreach ($db->query("select * from v_gateways where enabled and profile='external'") as $g) {
    if (!in_array($g['proxy'], ['127.0.0.1:5097', '127.0.0.1:5098'], true)) {
        continue;
    }
    echo '<gateway name="'.$g['gateway_uuid'].'">'.PHP_EOL;
    $g['register'] = $g['register'] ? 'true' : 'false';
    if ($g['password']) {
        $g['password'] = SofiaCredentialEnvelope::resolve($g['gateway_uuid'], $g['password'], $key);
    }
    foreach (['username','password','realm','proxy','register','register_transport','context'] as $name) {
        if ($g[$name] !== null && $g[$name] !== '') {
            echo '<param name="'.str_replace('_','-',$name).'" value="'.htmlspecialchars($g[$name], ENT_QUOTES | ENT_XML1).'"/>'.PHP_EOL;
        }
    }
    echo '</gateway>'.PHP_EOL;
}
