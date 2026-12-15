<?php

namespace App\Services\PBX;

final class AdmissionReadiness
{
    public static function inspect(string $tenant, FreeSwitchService $switch): array
    {
        $url = OutboundAdmission::url();
        $checks = [
            'endpoint' => $url !== null,
            'credential' => OutboundAdmission::credential($tenant) !== null,
            'cdr' => filled(config('nexvary.freeswitch.cdr_secret')),
        ];
        foreach (['mod_lua', 'mod_curl', 'mod_xml_cdr'] as $module) {
            $checks[$module] = trim((string) $switch->api('module_exists '.$module)) === 'true';
        }
        // Probe the same HTTPS path from FreeSWITCH without any subscriber data or token.
        $nonce = bin2hex(random_bytes(16));
        $checks['callback'] = $url && $checks['mod_curl'] &&
            trim((string) $switch->api("curl $url secure connect-timeout 2 timeout 3 post probe%3D$nonce")) === "NX-PROBE:$nonce";

        return $checks;
    }
}
