<?php

namespace App\Services\PBX;

use App\Models\Extension;
use App\Services\PBX\Flow\FlowCompiler;
use App\Models\InboundRoute;
use App\Models\Trunk;
use App\Models\SipProfile;
use Closure;
use DOMComment;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Writes FreeSWITCH configuration files in the FusionPBX directory layout.
 *
 * Key design (following the FusionPBX multi-tenancy model):
 *
 *   Extensions:  directory/{sip_domain}/{number}.xml
 *                user_context = {sip_domain}   (not "default")
 *
 *   Inbound:     dialplan/public/nexvary-inbound-{id}.xml
 *                transfer target:  {dest} XML {sip_domain}
 *
 *   Outbound:    dialplan/{sip_domain}/nexvary-outbound-routes.xml
 *
 *   Gateways:    sip_profiles/external/nexvary-trunk-{id}.xml
 *
 * This isolates each tenant into its own FreeSWITCH context so two tenants
 * can share the same extension number without conflicts.
 *
 * FusionPBX reference implementation studied at commit referenced in
 * docs/OPEN_SOURCE_COMPONENTS.md. Configuration patterns adapted, not copied.
 */
class FusionPbxConfigService
{
    public function __construct(
        private readonly string $confDir,
    ) {}

    public static function make(): static
    {
        return new static(
            confDir: config('nexvary.freeswitch.conf_dir', '/etc/freeswitch'),
        );
    }

    // ── Extensions ────────────────────────────────────────────────────────────

    public const EXTENSION_NUMBER_PATTERN = '/\A[0-9A-Za-z+][0-9A-Za-z+_.-]{0,19}\z/';
    private const DND_DIAL_STRING = 'error/USER_BUSY';

    public const SIP_DOMAIN_PATTERN = '/\A[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*\z/';

    public function withExtensionLock(Closure $operation): mixed
    {
        return $this->withConfigLock("{$this->confDir}/directory/.nexvary-extension.lock", $operation);
    }

    public function withTrunkLock(Trunk $trunk, Closure $operation): mixed
    {
        return $this->withConfigLock($this->trunkPath($trunk) . '.lock', $operation);
    }

    private function withConfigLock(string $path, Closure $operation): mixed
    {
        PbxMode::requireLocalManagement();

        $this->ensureDir(dirname($path));
        abort_if(is_link($path), 409, 'The PBX configuration lock is a symbolic link.');
        $lock = fopen($path, 'c');
        if ($lock === false) {
            throw new RuntimeException('Unable to open the PBX configuration lock.');
        }

        try {
            // The shared PBX group must be able to reopen the lock after a container restart.
            if ((fstat($lock)['mode'] & 0777) !== 0660 && !chmod($path, 0660)) {
                throw new RuntimeException('Unable to secure the PBX configuration lock.');
            }
            $deadline = hrtime(true) + 5_000_000_000;
            do {
                if (flock($lock, LOCK_EX | LOCK_NB, $wouldBlock)) {
                    return $operation();
                }
                if (!$wouldBlock) {
                    throw new RuntimeException('Unable to acquire the PBX configuration lock.');
                }
                usleep(25_000);
            } while (hrtime(true) < $deadline);

            abort(503, 'PBX configuration is busy. Retry shortly.');
        } finally {
            fclose($lock);
        }
    }

    public function hasPendingExtensionOperation(): bool
    {
        $path = $this->extensionOperationPath();

        return is_link($path) || File::exists($path);
    }

    public function readPendingExtensionOperation(): ?array
    {
        return $this->readOperationJournal($this->extensionOperationPath(), 'SIP extension');
    }

    public function recordExtensionOperation(array $operation): void
    {
        $this->recordOperationJournal($this->extensionOperationPath(), $operation);
    }

    public function clearExtensionOperation(): void
    {
        $this->clearOperationJournal($this->extensionOperationPath(), 'SIP extension');
    }

    private function extensionOperationPath(): string
    {
        return "{$this->confDir}/directory/.nexvary-extension-operation";
    }

    private function readOperationJournal(string $path, string $feature): ?array
    {
        abort_if(is_link($path), 503, "The {$feature} operation journal is a symbolic link.");
        if (!File::exists($path)) {
            return null;
        }
        abort_unless(is_file($path), 503, "The {$feature} operation journal is not a regular file.");

        return json_decode(Crypt::decryptString(File::get($path)), true, flags: JSON_THROW_ON_ERROR);
    }

    private function recordOperationJournal(string $path, array $operation): void
    {
        $encrypted = Crypt::encryptString(json_encode($operation, JSON_THROW_ON_ERROR));
        $this->replaceProtectedConfigFile($path, $encrypted);
    }

    private function clearOperationJournal(string $path, string $feature): void
    {
        PbxMode::requireLocalManagement();
        if (!File::delete($path)) {
            throw new RuntimeException("Unable to remove the completed {$feature} operation journal.");
        }
    }

    public function writeExtensionConfig(Extension $extension, string $sipPassword, string $domain = 'default'): void
    {
        PbxMode::requireLocalManagement();

        $path = $this->extensionPath($extension, $domain);
        if (config('nexvary.freeswitch.manage_tenant_xml') && $domain !== 'default') {
            $this->ensureTenantManifests($domain);
        }
        $this->ensureDirectPickupDialplan($extension, $domain);
        $this->replaceProtectedConfigFile($path, $this->renderExtensionXml($extension, $sipPassword, $domain));
    }

    public function snapshotExtensionConfig(Extension $extension, string $domain): ?string
    {
        $path = $this->extensionPath($extension, $domain);

        if (!File::exists($path)) {
            return null;
        }

        abort_unless(is_file($path), 409, 'The SIP directory entry is not a regular file.');
        $xml = File::get($path);
        abort_unless(
            $this->ownsExtensionConfig($extension, $domain, $xml),
            409,
            'The SIP directory entry conflicts with this extension.'
        );

        return $xml;
    }

    public function ownsExtensionConfig(Extension $extension, string $domain, string $xml): bool
    {
        $document = new DOMDocument();
        if ($xml === '' || !$document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) || $document->doctype !== null) {
            return false;
        }

        $xpath = new DOMXPath($document);
        $users = $xpath->query('/include/user');
        $realm = $xpath->evaluate('string(/include/user/variables/variable[@name="domain_name"]/@value)');
        $context = $xpath->evaluate('string(/include/user/variables/variable[@name="user_context"]/@value)');
        if ($users->length !== 1 || $users->item(0)->getAttribute('id') !== $extension->number
            || $realm !== $domain || $context !== $domain) {
            return false;
        }

        foreach ($xpath->query('/comment()') as $comment) {
            if ($comment instanceof DOMComment && str_starts_with(trim($comment->data), 'NEXVARY extension ID: ')) {
                return trim($comment->data) === 'NEXVARY extension ID: ' . $extension->getKey();
            }
        }

        // Older files have no record ID. Only adopt a tenant entry whose existing
        // credential matches the stored digest and whose product and realm agree.
        $header = "NEXVARY CX Cloud — Extension {$extension->number} @ {$domain} | Generated: ";
        $digest = $extension->getRawOriginal('sip_password');
        $password = $xpath->evaluate('string(/include/user/params/param[@name="password"]/@value)');
        return $domain !== 'default'
            && str_starts_with(trim($xpath->evaluate('string(/comment()[1])')), $header)
            && is_string($digest) && $password !== '' && hash_equals($digest, hash('sha256', $password));
    }

    public function ensureManagedExtensionIdentity(Extension $extension, string $domain): void
    {
        $this->withExtensionLock(function () use ($extension, $domain) {
            abort_if($this->hasPendingExtensionOperation(), 503, 'The extension directory has an operation pending recovery.');
            $snapshot = $this->snapshotExtensionConfig($extension, $domain);
            abort_if($snapshot === null, 409, 'The agent extension must have a managed SIP directory entry.');
            $document = new DOMDocument();
            $document->loadXML($snapshot, LIBXML_NONET);
            $xpath = new DOMXPath($document);
            $identity = $xpath->evaluate('string(/include/user/variables/variable[@name="nexvary_extension_id"]/@value)');
            abort_if($identity !== '' && $identity !== $extension->id, 409, 'The agent extension identity requires operator review.');
            if ($identity === '') {
                $this->updateExtensionVariables($extension, ['nexvary_extension_id' => $extension->id], $domain);
            }
        });
    }

    public function restoreExtensionConfig(Extension $extension, string $domain, ?string $snapshot): void
    {
        if ($snapshot === null) {
            $this->deleteExtensionConfig($extension, $domain);
            return;
        }

        $this->replaceProtectedConfigFile($this->extensionPath($extension, $domain), $snapshot);
    }

    public function deleteExtensionConfig(Extension $extension, string $domain = 'default'): void
    {
        PbxMode::requireLocalManagement();

        $path = $this->extensionPath($extension, $domain);
        if (File::exists($path) && !File::delete($path)) {
            throw new RuntimeException('Unable to remove extension configuration.');
        }
    }

    public function replaceMailboxPin(Extension $extension, string $domain, int $pin): void
    {
        PbxMode::requireLocalManagement();
        $xml = $this->snapshotExtensionConfig($extension, $domain);
        abort_unless($xml !== null && $this->ownsExtensionConfig($extension, $domain, $xml), 409);
        $document = new DOMDocument();
        abort_unless($document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING), 409);
        $params = (new DOMXPath($document))->query('/include/user/params/param[@name="vm-password"]');
        abort_unless($params->length === 1 && $params->item(0)->getAttribute('value') === (string) $extension->voicemail_pin, 409);
        $params->item(0)->setAttribute('value', (string) $pin);
        $this->replaceProtectedConfigFile($this->extensionPath($extension, $domain), $document->saveXML());
    }

    public function updateExtensionVariables(Extension $extension, array $variables, string $domain): void
    {
        PbxMode::requireLocalManagement();

        $path = $this->extensionPath($extension, $domain);
        abort_unless(is_file($path), 409, 'The extension must have a managed SIP directory entry.');
        $document = new DOMDocument();
        if (!$document->loadXML(File::get($path), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new RuntimeException('Unable to read extension configuration.');
        }

        $xpath = new DOMXPath($document);
        $container = $xpath->query('/include/user/variables')->item(0);
        if (!$container instanceof DOMElement) {
            throw new RuntimeException('Extension configuration has no variables section.');
        }

        $existing = [];
        foreach ($xpath->query('variable', $container) as $variable) {
            $existing[$variable->getAttribute('name')] = $variable;
        }
        if (array_intersect(array_keys($variables), [
            'do_not_disturb', 'call_forward_all', 'nexvary_follow_me', 'call_timeout', 'nexvary_direct_pickup_target',
        ]) !== []) {
            $params = $xpath->query('/include/user/params')->item(0);
            if (!$params instanceof DOMElement) {
                throw new RuntimeException('Extension configuration has no parameters section.');
            }
            $dialString = $xpath->query('param[@name="dial-string"]', $params)->item(0);
            $managed = $dialString && ($dialString->getAttribute('nexvary-managed') === 'true'
                || $dialString->getAttribute('value') === self::DND_DIAL_STRING);
            $desired = $this->extensionDialString($extension, $domain);
            if ($desired !== null) {
                abort_if($dialString && !$managed, 409, 'The extension has an operator-defined dial string.');
                if (!$dialString) {
                    $dialString = $params->appendChild($document->createElement('param'));
                    $dialString->setAttribute('name', 'dial-string');
                }
                $dialString->setAttribute('nexvary-managed', 'true');
                $dialString->setAttribute('value', $desired);
            } elseif ($managed) {
                $params->removeChild($dialString);
            }

            if ($extension->direct_pickup_enabled || isset($existing['nexvary_direct_pickup_target'])) {
                $this->ensureDirectPickupDialplan($extension, $domain);
                $normalDialString = $dialString && !$managed ? $dialString->getAttribute('value') : $desired;
                $variables['nexvary_direct_pickup_target'] = $this->directPickupTarget($extension, $domain, $normalDialString);
            }
        }

        foreach ($variables as $name => $value) {
            $variable = $existing[$name] ?? null;
            if ($variable === null) {
                $variable = $container->appendChild($document->createElement('variable'));
                $variable->setAttribute('name', $name);
            }
            $variable->setAttribute('value', $value);
        }

        $this->replaceProtectedConfigFile($path, $document->saveXML());
    }

    public static function validExtensionIdentity(string $number, string $domain): bool
    {
        return preg_match(self::EXTENSION_NUMBER_PATTERN, $number) === 1
            && strlen($domain) <= 253
            && preg_match(self::SIP_DOMAIN_PATTERN, $domain) === 1;
    }

    private function directPickupTarget(Extension $extension, string $domain, ?string $dialString): string
    {
        return $extension->enabled && $extension->direct_pickup_enabled && $dialString === null
            && ctype_digit($extension->number) && str_contains($domain, '.') && config('nexvary.freeswitch.manage_tenant_xml')
            ? $extension->getKey()
            : '';
    }

    private function ensureDirectPickupDialplan(Extension $extension, string $domain): void
    {
        if ($this->directPickupTarget($extension, $domain, null) === '') {
            return;
        }

        $this->assertTenantManifestsManaged($domain);
        $path = "{$this->confDir}/dialplan/{$domain}/zz-nexvary-direct-pickup.xml";
        abort_if(is_link(dirname($path)) || (file_exists($path) && !is_file($path)), 409,
            'The direct pickup dialplan requires operator review.');
        $xml = strtr(File::get(resource_path('pbx/direct-pickup.xml')), [
            '__REALM__' => $domain,
            '__REALM_PATTERN__' => preg_quote($domain, '~'),
        ]);
        $this->installTenantManifest($path, $xml);
        abort_unless(File::get($path) === $xml, 409, 'The direct pickup dialplan requires operator review.');
    }

    private function extensionDialString(Extension $extension, string $domain): ?string
    {
        if ($extension->dnd_enabled) {
            return self::DND_DIAL_STRING;
        }
        if (!config('nexvary.freeswitch.manage_tenant_xml')) {
            return null;
        }
        $targets = $extension->forward_enabled ? [$extension->forward_destination] : ($extension->follow_me_destinations ?? []);
        $targets = array_filter($targets, fn ($target) => is_string($target) && $target !== $extension->number
            && self::validExtensionIdentity($target, $domain));
        if ($targets === []) {
            return null;
        }

        if ($extension->forward_enabled) {
            return "user/{$extension->forward_destination}@{$domain}";
        }

        $timeout = max(1, (int) ($extension->call_timeout ?? 30));
        $legs = array_map(fn (string $target) => "[leg_timeout={$timeout}]user/{$target}@{$domain}", $targets);

        return '{originate_continue_on_timeout=true,ignore_early_media=true}'.implode('|', $legs);
    }

    private function extensionPath(Extension $extension, string $domain): string
    {
        if (!self::validExtensionIdentity($extension->number, $domain)) {
            throw new RuntimeException('Invalid SIP extension number or domain.');
        }

        $directory = "{$this->confDir}/directory/{$domain}";
        $path = "{$directory}/{$extension->number}.xml";
        abort_if(is_link($directory) || is_link($path), 409, 'The SIP directory entry is a symbolic link.');

        return $path;
    }

    private function replaceProtectedConfigFile(string $path, string $xml): void
    {
        PbxMode::requireLocalManagement();

        $directory = dirname($path);
        $this->ensureDir($directory);
        $temporary = tempnam($directory, '.nexvary-config-');
        if ($temporary === false) {
            throw new RuntimeException('Unable to stage protected PBX configuration.');
        }

        try {
            if (File::put($temporary, $xml) !== strlen($xml)
                || !chmod($temporary, 0640)
                || !File::move($temporary, $path)) {
                throw new RuntimeException('Unable to replace protected PBX configuration.');
            }
        } finally {
            if (File::exists($temporary)) {
                File::delete($temporary);
            }
        }
    }

    // ── Domain dialplan context ───────────────────────────────────────────────

    /**
     * Write the per-tenant dialplan context directory.
     * FreeSWITCH loads dialplan/{domain}/*.xml as the domain's context.
     * This ensures the directory exists so outbound routes land in the right context.
     */
    public function ensureDomainDialplanDir(string $domain): void
    {
        PbxMode::requireLocalManagement();

        $directory = "{$this->confDir}/dialplan/{$domain}";
        $this->ensureDir($directory);
        if (config('nexvary.freeswitch.manage_tenant_xml')) {
            $this->restoreManagedDirectoryAccess($directory);
        }
    }

    private function ensureTenantManifests(string $domain): void
    {
        abort_if(is_link("{$this->confDir}/dialplan/{$domain}"), 409, 'The SIP dialplan directory is a symbolic link.');
        $directory = "{$this->confDir}/directory/{$domain}";
        $this->ensureDir($directory);
        $this->restoreManagedDirectoryAccess($directory);
        $this->ensureDomainDialplanDir($domain);

        foreach ($this->tenantManifests($domain) as $path => $xml) {
            $this->installTenantManifest($path, $xml);
        }
    }

    private function restoreManagedDirectoryAccess(string $directory): void
    {
        $parent = dirname($directory);
        if (is_link($directory) || is_link($parent) || !is_dir($directory)) {
            return;
        }
        $directoryMode = fileperms($directory);
        $parentMode = fileperms($parent);

        // A restrictive umask may remove group access while preserving the inherited setgid bit.
        if ($directoryMode === false || $parentMode === false
            || ($directoryMode & 07777) !== 02700 || ($parentMode & 07777) !== 02770
            || filegroup($directory) !== filegroup($parent)) {
            return;
        }

        if (!chmod($directory, 02770)) {
            throw new RuntimeException('Unable to restore shared access to the managed SIP directory.');
        }
    }

    public function ensureSipProfileTenantRouting(string $domain): void
    {
        $this->withExtensionLock(function () use ($domain) {
            [$active, $inactive, $current] = $this->tenantManifestStates($domain);
            foreach ($active as $path => $xml) {
                abort_if($current[$path] === $inactive[$path], 409, 'SIP routing for this tenant is suspended.');
            }
            $this->ensureTenantManifests($domain);
            foreach ($active as $path => $xml) {
                if ($current[$path] !== null && $current[$path] !== $xml) {
                    $this->replaceProtectedConfigFile($path, $xml);
                }
            }
        });
    }

    public function setTenantManifestsSuspended(string $domain, bool $suspended): void
    {
        [$active, $inactive, $current] = $this->tenantManifestStates($domain);

        // Fence the dialplan first when taking the tenant offline. Both changes are
        // staged on disk before one reload. The per-tenant fragments stay in place.
        $target = $suspended ? array_reverse($inactive, true) : $active;
        foreach ($target as $path => $xml) {
            if ($xml !== $current[$path]) {
                $this->replaceProtectedConfigFile($path, $xml);
            }
        }
    }

    public function assertTenantManifestsManaged(string $domain): void
    {
        $this->tenantManifestStates($domain);
    }

    private function tenantManifestStates(string $domain): array
    {
        PbxMode::requireLocalManagement();
        abort_unless(config('nexvary.freeswitch.manage_tenant_xml') && str_contains($domain, '.')
            && self::validExtensionIdentity('0', $domain), 409, 'This SIP domain is not managed by the standalone installer.');

        $active = $this->tenantManifests($domain);
        $inactive = $this->tenantManifests($domain, true);
        $current = [];
        foreach ($active as $path => $xml) {
            abort_if(is_link($path) || (file_exists($path) && !is_file($path)), 409,
                'The SIP tenant manifest has an unexpected file type.');
            $current[$path] = is_file($path) ? File::get($path) : null;
            $legacy = str_replace('sofia_contact(*/', 'sofia_contact(internal/', $xml);
            abort_unless(in_array($current[$path], [null, $xml, $inactive[$path], $legacy], true), 409,
                'A manually maintained SIP tenant manifest requires operator review.');
        }

        return [$active, $inactive, $current];
    }

    private function tenantManifests(string $domain, bool $suspended = false): array
    {
        $directoryPath = "{$this->confDir}/directory/{$domain}.xml";
        $dialplanPath = "{$this->confDir}/dialplan/{$domain}.xml";

        if ($suspended) {
            return [
                $directoryPath => "<include>\n  <domain name=\"{$domain}\"><users/></domain>\n</include>\n",
                $dialplanPath => <<<XML
<include>
  <context name="{$domain}">
    <extension name="nexvary-tenant-suspended">
      <condition field="destination_number" expression="^.*$">
        <action application="hangup" data="CALL_REJECTED"/>
      </condition>
    </extension>
  </context>
</include>

XML,
            ];
        }

        $directory = <<<'XML'
<include>
  <domain name="%s">
    <params>
      <param name="dial-string" value="${sofia_contact(*/${dialed_user}@${dialed_domain})}"/>
    </params>
    <users>
      <X-PRE-PROCESS cmd="include" data="%s/*.xml"/>
    </users>
  </domain>
</include>

XML;
        $dialplan = <<<'XML'
<include>
  <context name="%s">
    <X-PRE-PROCESS cmd="include" data="%s/*.xml"/>
    <extension name="nexvary-local-extension">
      <condition field="destination_number" expression="^([0-9A-Za-z+][0-9A-Za-z+_.-]{0,19})$">
        <action application="bridge" data="user/$1@%s"/>
      </condition>
    </extension>
  </context>
</include>

XML;
        return [
            $directoryPath => sprintf($directory, $domain, $domain),
            $dialplanPath => sprintf($dialplan, $domain, $domain, $domain),
        ];
    }

    private function installTenantManifest(string $path, string $xml): void
    {
        abort_if(is_link($path), 409, 'The SIP tenant manifest is a symbolic link.');
        if (is_file($path)) {
            return;
        }

        $temporary = tempnam(dirname($path), '.tenant-');
        if ($temporary === false) {
            throw new RuntimeException('Unable to stage the SIP tenant manifest.');
        }

        try {
            if (File::put($temporary, $xml) !== strlen($xml) || !chmod($temporary, 0640)) {
                throw new RuntimeException('Unable to write the SIP tenant manifest.');
            }
            if (!@link($temporary, $path) && (!is_file($path) || is_link($path))) {
                throw new RuntimeException('Unable to install the SIP tenant manifest.');
            }
        } finally {
            File::delete($temporary);
        }
    }

    // ── Trunks / Gateways ─────────────────────────────────────────────────────

    /**
     * @param string $password  Plaintext SIP credential for the protected gateway XML.
     *                          Durable credentials are encrypted in the database.
     */
    public function writeTrunkConfig(Trunk $trunk, string $password = ''): void
    {
        PbxMode::requireLocalManagement();

        $path = $this->trunkPath($trunk);
        $snapshot = $this->snapshotTrunkConfig($trunk);
        $existingPassword = $this->trunkPassword($trunk, $snapshot);
        $this->replaceProtectedConfigFile($path, $this->renderGatewayXml($trunk, $password !== '' ? $password : $existingPassword));
    }

    public function snapshotTrunkConfig(Trunk $trunk): ?string
    {
        $path = $this->trunkPath($trunk);
        abort_if(is_link($path), 409, 'The SIP gateway configuration is a symbolic link.');

        return File::exists($path) ? File::get($path) : null;
    }

    public function restoreTrunkConfig(Trunk $trunk, ?string $snapshot): void
    {
        if ($snapshot === null) {
            $this->deleteTrunkConfig($trunk);

            return;
        }
        $this->replaceProtectedConfigFile($this->trunkPath($trunk), $snapshot);
    }

    public function deleteTrunkConfig(Trunk $trunk): void
    {
        PbxMode::requireLocalManagement();

        $path = $this->trunkPath($trunk);
        if (File::exists($path) && !File::delete($path)) {
            throw new RuntimeException('Unable to remove the SIP gateway configuration.');
        }
    }

    private function trunkPath(Trunk $trunk): string
    {
        return "{$this->confDir}/sip_profiles/external/nexvary-trunk-{$trunk->id}.xml";
    }

    public function trunkPassword(Trunk $trunk, ?string $snapshot): string
    {
        if ($snapshot === null) {
            return $trunk->sip_secret ?? $trunk->getRawOriginal('password') ?? '';
        }

        $document = new DOMDocument();
        abort_unless($snapshot !== '' && $document->loadXML($snapshot, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
            && $document->doctype === null, 409, 'The existing SIP gateway configuration could not be read.');
        $xpath = new DOMXPath($document);
        $gateways = $xpath->query('/include/gateway');
        abort_unless($gateways->length === 1 && $gateways->item(0)->getAttribute('name') === "nexvary-{$trunk->id}",
            409, 'The existing SIP gateway configuration belongs to a different gateway.');

        return $xpath->evaluate('string(/include/gateway/param[@name="password"]/@value)');
    }

    /** Alias used by TrunkController. */
    public function deleteTrunk(Trunk $trunk): void
    {
        $this->deleteTrunkConfig($trunk);
    }

    // ── Dialplan — Inbound Routes ─────────────────────────────────────────────

    /**
     * Write an inbound (public context) dialplan extension.
     *
     * @param array $route  Must contain: id, did, destination, domain
     *                      'domain' is the tenant SIP domain used as transfer context.
     */
    public function writeInboundRoute(array $route): void
    {
        PbxMode::requireLocalManagement();

        $dir = "{$this->confDir}/dialplan/public";
        $this->ensureDir($dir);

        $xml  = $this->renderInboundRouteXml($route);
        $path = "{$dir}/nexvary-inbound-{$route['id']}.xml";
        File::put($path, $xml);
        Log::info("FreeSWITCH inbound route written: {$path}", ['domain' => $route['domain'] ?? 'default']);
    }

    public function deleteInboundRoute(array $route): void
    {
        PbxMode::requireLocalManagement();

        $path = "{$this->confDir}/dialplan/public/nexvary-inbound-{$route['id']}.xml";
        if (File::exists($path)) {
            File::delete($path);
        }
    }

    // ── Dialplan — Outbound Routes ────────────────────────────────────────────

    /**
     * Write an outbound route into the tenant's domain dialplan context.
     *
     * @param array $route  Must contain: id, pattern, gateway, domain
     */
    public function writeOutboundRoute(array $route): void
    {
        PbxMode::requireLocalManagement();

        $domain = $route['domain'] ?? 'default';
        $dir    = "{$this->confDir}/dialplan/{$domain}";
        $this->ensureDir($dir);

        $xml  = $this->renderOutboundRouteXml($route);
        $path = "{$dir}/nexvary-outbound-{$route['id']}.xml";
        File::put($path, $xml);
        Log::info("FreeSWITCH outbound route written: {$path}", ['domain' => $domain]);
    }

    public function deleteOutboundRoute(array $route): void
    {
        PbxMode::requireLocalManagement();

        $domain = $route['domain'] ?? 'default';
        $path   = "{$this->confDir}/dialplan/{$domain}/nexvary-outbound-{$route['id']}.xml";
        if (File::exists($path)) {
            File::delete($path);
        }

        // Also check default path (migration safety)
        $legacy = "{$this->confDir}/dialplan/default/nexvary-outbound-{$route['id']}.xml";
        if (File::exists($legacy)) {
            File::delete($legacy);
        }
    }

    public function reconcileInboundRoute(array $route, bool $enabled, Closure $reload): void
    {
        abort_unless(Str::isUuid($route['id']) && (!$enabled || preg_match(self::SIP_DOMAIN_PATTERN, $route['domain'] ?? '')), 422, 'Invalid inbound route identity.');
        $path = "{$this->confDir}/dialplan/public/nexvary-inbound-{$route['id']}.xml";
        $this->reconcileLocalConfig($path, [$path => $enabled ? $this->renderInboundRouteXml($route) : null], $reload, 'inbound route');
    }

    public function outboundProjectionNeedsRefresh(string $domain): bool
    {
        abort_unless(preg_match(self::SIP_DOMAIN_PATTERN, $domain), 422, 'Invalid outbound route domain.');
        $file = "{$this->confDir}/dialplan/{$domain}/nexvary-outbound-routes.xml";
        abort_if(is_link(dirname($file)) || is_link($file), 409, 'The PBX configuration path is a symbolic link.');

        if (!File::isFile($file)) {
            return false;
        }

        $configuration = File::get($file);

        return str_contains($configuration, 'nexvary_managed_outbound=true')
            || (str_contains($configuration, 'application="bridge" data="sofia/gateway/nexvary-')
                && !str_contains($configuration, 'data="nexvary_gateway_id='));
    }

    public function reconcileOutboundRoutes(string $domain, array $routes, array $legacyIds, Closure $reload, bool $skipUnchanged = false, ?array $admission = null): void
    {
        abort_unless(preg_match(self::SIP_DOMAIN_PATTERN, $domain), 422, 'Invalid outbound route domain.');
        $directory = "{$this->confDir}/dialplan/{$domain}";
        $path = "{$directory}/nexvary-outbound-routes.xml";
        $script = "{$directory}/nexvary-outbound-admission.lua";
        $protected = $admission !== null;
        $scriptContents = null;
        if ($protected && $routes !== []) {
            abort_unless(Str::isUuid($admission['tenant']), 422, 'Invalid outbound admission tenant.');
            if ($admission['endpoint'] !== null && $admission['credential'] !== null) {
                $scriptContents = strtr(File::get(resource_path('pbx/outbound-admission.lua')), [
                    '__TENANT__' => $admission['tenant'],
                    '__ENDPOINT__' => $admission['endpoint'],
                    '__CREDENTIAL__' => $admission['credential'],
                ]);
            }
        }
        $extensions = [];
        $hasFallback = count($routes) > 1;
        foreach ($routes as $route) {
            abort_unless(Str::isUuid($route['id']), 422, 'Invalid outbound route identity.');
            $extensions[] = $this->renderOutboundExtension($route, $hasFallback, $protected ? $script : null);
        }
        if (!$protected && $extensions !== []) {
            // A stale client must not place a private call via an unguarded route.
            array_unshift($extensions, <<<'XML'
  <extension name="nexvary-private-outbound-requires-admission">
    <condition field="destination_number" expression="^\+?[1-9][0-9]{6,14}$"/>
    <condition field="${sip_h_X-Nexvary-Privacy}:${sip_h_X-Nexvary-Route}:${sip_h_Privacy}:${sip_privacy}" expression="(?i)^(?!::(?:none)?:(?:none)?$).*">
      <action application="respond" data="403 Privacy unavailable"/>
      <action application="hangup" data="CALL_REJECTED"/>
    </condition>
  </extension>
XML);
        }
        $files = [$script => $scriptContents, $path => $extensions === [] ? null : $this->wrapOutboundExtensions(implode("\n", $extensions))];
        foreach ($legacyIds as $id) {
            abort_unless(Str::isUuid($id), 422, 'Invalid outbound route identity.');
            $filename = "nexvary-outbound-{$id}.xml";
            $files["{$directory}/{$filename}"] = null;
            $files["{$this->confDir}/dialplan/default/{$filename}"] = null;
        }
        $this->reconcileLocalConfig($path, $files, $reload, 'outbound routes', $skipUnchanged);
    }

    public function reconcileNumberTranslations(string $domain, ?string $xml, array $legacyIds, Closure $reload): void
    {
        PbxMode::requireLocalManagement();
        abort_unless(preg_match(self::SIP_DOMAIN_PATTERN, $domain), 422, 'Invalid number translation domain.');
        $directory = "{$this->confDir}/dialplan/{$domain}";
        // Apply after secure-media checks and before managed route selection.
        $path = "{$directory}/01-nexvary-number-translations.xml";
        $files = [$path => $xml];
        foreach ($legacyIds as $id) {
            abort_unless(Str::isUuid($id), 422, 'Invalid number translation identity.');
            $files["{$directory}/nexvary-translate-{$id}.xml"] = null;
        }
        $this->reconcileLocalConfig($path, $files, $reload, 'number translation', true);
    }

    // ── CDR webhook ──────────────────────────────────────────────────────────

    /**
     * Write the xml_cdr.conf.xml that makes FreeSWITCH POST call records to Laravel.
     *
     * @param string $appUrl   The public base URL of the NEXVARY app (e.g. https://cx.example.com)
     * @param string $secret   The NEXVARY_CDR_SECRET value (never logged)
     */
    public function writeCdrConfig(string $appUrl, string $secret, ?string $caFile = null, ?string $errorDirectory = null): void
    {
        PbxMode::requireLocalManagement();

        $url = parse_url($appUrl);
        abort_unless(is_array($url) && ($url['scheme'] ?? '') === 'https' && isset($url['host'])
            && !isset($url['user']) && !isset($url['pass']) && !isset($url['query']) && !isset($url['fragment'])
            && $secret !== '', 422, 'CDR delivery requires an HTTPS URL and a shared secret.');
        abort_if($caFile !== null && (!str_starts_with($caFile, '/') || !is_readable($caFile) || !is_file($caFile)), 422, 'The CDR CA file is invalid.');
        $document = new \DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;
        $document->appendChild($document->createComment(' NEXVARY managed CDR delivery '));
        $configuration = $document->appendChild($document->createElement('configuration'));
        $configuration->setAttribute('name', 'xml_cdr.conf');
        $settings = $configuration->appendChild($document->createElement('settings'));
        $parameters = [
            'url' => rtrim($appUrl, '/').'/webhooks/freeswitch/cdr',
            'retries' => '3',
            'delay' => '5',
            'timeout' => '5',
            'auth-scheme' => 'basic',
            'cred' => 'nexvary:'.$secret,
            'encode' => 'textxml',
            'enable-cacert-check' => 'true',
            'enable-ssl-verifyhost' => 'true',
            'log-b-leg' => 'false',
        ];
        if ($caFile !== null) {
            $parameters['ssl-cacert-file'] = $caFile;
        }
        if ($errorDirectory !== null) {
            $parameters['err-log-dir'] = $errorDirectory;
        }
        foreach ($parameters as $name => $value) {
            $param = $settings->appendChild($document->createElement('param'));
            $param->setAttribute('name', $name);
            $param->setAttribute('value', $value);
        }

        $path = "{$this->confDir}/autoload_configs/xml_cdr.conf.xml";
        abort_if(is_link(dirname($path)) || is_link($path), 409, 'The CDR configuration path is a symbolic link.');
        $this->withConfigLock($path.'.lock', fn () => $this->replaceProtectedConfigFile($path, $document->saveXML()));
    }

    // ── IVR ───────────────────────────────────────────────────────────────────

    public function reconcileIvrDialplan(string $domain, string $menuId, ?array $menu, Closure $reload): void
    {
        PbxMode::requireLocalManagement();
        abort_unless(preg_match(self::SIP_DOMAIN_PATTERN, $domain) && Str::isUuid($menuId), 422, 'Invalid IVR identity.');

        $path = "{$this->confDir}/dialplan/{$domain}/nexvary-ivr-{$menuId}.xml";
        $this->reconcileLocalConfig($path, [
            "{$this->confDir}/ivr_menus/nexvary-ivr-{$menuId}.xml" => $menu === null ? null : $this->renderIvrMenuXml($menuId, $menu),
            $path => $menu === null ? null : $this->renderIvrDialplanXml($menuId, $domain),
        ], $reload, 'IVR');
    }

    // ── Templates ─────────────────────────────────────────────────────────────

    private function renderExtensionXml(Extension $extension, string $password, string $domain): string
    {
        $id = $extension->getKey();
        $password = htmlspecialchars($password, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $number  = htmlspecialchars($extension->number, ENT_XML1);
        $dom     = htmlspecialchars($domain, ENT_XML1);
        $vmPin   = htmlspecialchars((string) $extension->voicemail_pin, ENT_XML1);
        $dnd     = $extension->dnd_enabled ? 'true' : 'false';
        $dialString = $this->extensionDialString($extension, $domain);
        $pickupTarget = $this->directPickupTarget($extension, $domain, $dialString);
        $pickupVariable = $pickupTarget === '' ? ''
            : "\n      <variable name=\"nexvary_direct_pickup_target\" value=\"{$pickupTarget}\"/>";
        $dialParam = $dialString !== null
            ? sprintf("\n      <param name=\"dial-string\" nexvary-managed=\"true\" value=\"%s\"/>", $dialString)
            : '';
        $fwd     = htmlspecialchars($extension->forward_destination ?? '', ENT_XML1 | ENT_QUOTES | ENT_DISALLOWED);
        $fwdEnabled = $extension->forward_enabled ? 'true' : 'false';
        $timeout = $extension->call_timeout ?? 30;
        $desc    = htmlspecialchars($extension->description ?? '', ENT_XML1 | ENT_QUOTES | ENT_DISALLOWED);

        return <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<!-- NEXVARY CX Cloud — Extension {$number} @ {$dom} | Generated: {$this->timestamp()} -->
<!-- NEXVARY extension ID: {$id} -->
<include>
  <user id="{$number}">
    <params>
      <param name="password" value="{$password}"/>
      <param name="vm-password" value="{$vmPin}"/>{$dialParam}
    </params>
    <variables>
      <variable name="toll_allow" value="domestic,international,local"/>
      <variable name="accountcode" value="{$number}"/>
      <variable name="user_context" value="{$dom}"/>
      <variable name="domain_name" value="{$dom}"/>
      <variable name="nexvary_extension_id" value="{$id}"/>
      <variable name="effective_caller_id_name" value="{$desc}"/>
      <variable name="effective_caller_id_number" value="{$number}"/>
      <variable name="outbound_caller_id_name" value="{$desc}"/>
      <variable name="outbound_caller_id_number" value="{$number}"/>
      <variable name="limit_max" value="5"/>
      <variable name="limit_destination" value="error/user_busy"/>
      <variable name="missed_call_app" value="email"/>
      <variable name="missed_call_data" value=""/>
      <variable name="transfer_fallback_extension" value="operator"/>
      <variable name="do_not_disturb" value="{$dnd}"/>
      <variable name="call_forward_all" value="{$fwd}"/>
      <variable name="call_forward_all_enabled" value="{$fwdEnabled}"/>
      <variable name="call_timeout" value="{$timeout}"/>{$pickupVariable}
      <variable name="sip_force_expires" value="60"/>
      <variable name="user_record" value="none"/>
    </variables>
  </user>
</include>
XML;
    }

    private function renderGatewayXml(Trunk $trunk, string $password = ''): string
    {
        $flags = ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED;
        $name = "nexvary-{$trunk->id}";
        $hostname = $trunk->sip_host;
        $registrar = filter_var($hostname, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? "[{$hostname}]" : $hostname;
        if ($trunk->sip_port && $trunk->sip_port !== 5060) {
            $registrar .= ":{$trunk->sip_port}";
        }
        $host = htmlspecialchars($registrar, $flags);
        $proxy = htmlspecialchars($trunk->proxy ?: $registrar, $flags);
        $user = htmlspecialchars($trunk->username ?? '', $flags);
        $pass = htmlspecialchars($password, $flags);
        $realm = htmlspecialchars($trunk->realm ?: $hostname, $flags);
        $transport = htmlspecialchars($trunk->transport ?? 'udp', $flags);
        $register = $trunk->enabled && $trunk->register && $trunk->auth_mode !== 'ip_acl' ? 'true' : 'false';
        $callerIdInFrom = $trunk->caller_id_in_from ? 'true' : 'false';
        $callerIdName = htmlspecialchars($trunk->caller_id_name ?? 'NEXVARY CX', $flags);
        $callerIdNum = htmlspecialchars($trunk->caller_id_number ?? '', $flags);

        return <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<!-- NEXVARY CX Cloud — Trunk {$trunk->id} | Generated: {$this->timestamp()} -->
<include>
  <gateway name="{$name}">
    <param name="username" value="{$user}"/>
    <param name="realm" value="{$realm}"/>
    <param name="from-domain" value="{$realm}"/>
    <param name="password" value="{$pass}"/>
    <param name="proxy" value="{$proxy}"/>
    <param name="register-proxy" value="{$host}"/>
    <param name="register" value="{$register}"/>
    <param name="register-transport" value="{$transport}"/>
    <param name="contact-params" value="transport={$transport}"/>
    <param name="caller-id-in-from" value="{$callerIdInFrom}"/>
    <param name="outbound-caller-id-name" value="{$callerIdName}"/>
    <param name="outbound-caller-id-number" value="{$callerIdNum}"/>
    <param name="retry-seconds" value="30"/>
    <param name="expire-seconds" value="3600"/>
    <param name="ping" value="25"/>
    <param name="ping-max" value="0"/>
    <param name="ping-min" value="1"/>
  </gateway>
</include>
XML;
    }

    private function renderInboundRouteXml(array $route): string
    {
        $target = $route['destination'] ?? '';
        if ($route['workflow'] ?? false) {
            abort_unless(Str::isUuid($target), 422, 'Invalid workflow destination.');
            $target = FlowCompiler::entry($target);
        } else {
            abort_unless(preg_match(self::EXTENSION_NUMBER_PATTERN, $target) || Str::isUuid($target), 422,
                'Choose a single dialplan destination.');
        }
        $did    = htmlspecialchars($route['did'] ?? '', ENT_XML1);
        $prefix = ($route['accept_e164_prefix'] ?? false) ? '\\+?' : '';
        $dest   = htmlspecialchars($target, ENT_XML1);
        $domain = htmlspecialchars($route['domain'] ?? 'default', ENT_XML1);
        $id     = $route['id'];

        // Transfer into the tenant's domain context, not the global "default".
        // This is the key FusionPBX pattern for multi-tenant inbound routing.
        return <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<!-- NEXVARY CX Cloud — Inbound Route {$id} → {$domain} | Generated: {$this->timestamp()} -->
<include>
  <extension name="nexvary-inbound-{$id}">
    <condition field="destination_number" expression="^{$prefix}{$did}$">
      <action application="set" data="domain_name={$domain}"/>
      <action application="set" data="tenant_domain={$domain}"/>
      <action application="set" data="nexvary_inbound_did=\${destination_number}"/>
      <action application="transfer" data="{$dest} XML {$domain}"/>
    </condition>
  </extension>
</include>
XML;
    }

    private function renderOutboundRouteXml(array $route): string
    {
        return $this->wrapOutboundExtensions($this->renderOutboundExtension($route));
    }

    private function wrapOutboundExtensions(string $extensions): string
    {
        return <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<include>
{$extensions}
</include>
XML;
    }

    private function renderOutboundExtension(array $route, bool $fallback = false, ?string $admissionScript = null): string
    {
        $rawPattern = $route['pattern'] ?? '.*';
        $pattern    = htmlspecialchars($rawPattern, ENT_XML1 | ENT_QUOTES);
        $rawGateway = $route['gateway'] ?? '';
        $gateway    = htmlspecialchars($rawGateway, ENT_XML1 | ENT_QUOTES);
        $prefix     = htmlspecialchars($route['prefix'] ?? '', ENT_XML1 | ENT_QUOTES);
        $id         = $route['id'];

        if ($route['frozen'] ?? false) {
            return <<<XML
  <extension name="nexvary-outbound-{$id}">
    <condition field="destination_number" expression="^{$pattern}$">
      <action application="respond" data="503 Outbound service temporarily suspended"/>
      <action application="hangup" data="NORMAL_TEMPORARY_FAILURE"/>
    </condition>
  </extension>
XML;
        }

        // An empty alternative reports declared groups even if the dial pattern
        // does not match an empty string. Only capturing groups define $1.
        $compiled = @preg_match('/(?:'.$rawPattern.')|/', '', $groups, PREG_UNMATCHED_AS_NULL);
        $dialTarget = $compiled === 1 && array_key_exists(1, $groups) ? '$1' : '${destination_number}';

        $continue = '';
        $bridgePolicy = '';
        if ($fallback) {
            $continue = ' continue="true"';
            $bridgePolicy = <<<XML
      <action application="set" data="hangup_after_bridge=true"/>
      <action application="set" data="continue_on_fail=INVALID_GATEWAY,GATEWAY_DOWN,NORMAL_TEMPORARY_FAILURE,NETWORK_OUT_OF_ORDER,DESTINATION_OUT_OF_ORDER,RECOVERY_ON_TIMER_EXPIRE"/>

XML;
        }

        $limits = $route['billing_limits'] ?? [];
        $billing = $this->renderOutboundBillingGuards($id, $rawPattern, $limits);
        $billingMarker = $limits === [] ? '' : '      <action application="set" data="nexvary_managed_outbound=true"/>'."\n";

        $gatewayId = str_starts_with($rawGateway, 'nexvary-') ? substr($rawGateway, 8) : '';
        $dialActions = Str::isUuid($gatewayId)
            ? '      <action application="set" data="nexvary_gateway_id='.$gatewayId.'"/>'."\n"
            : '      <action application="unset" data="nexvary_gateway_id"/>'."\n";
        $dialActions .= '      <action application="bridge" data="sofia/gateway/'.$gateway.'/'.$prefix.$dialTarget.'"/>';
        if ($admissionScript !== null) {
            $script = htmlspecialchars($admissionScript, ENT_XML1 | ENT_QUOTES);
            $dialActions = <<<XML
      <action application="set" data="nexvary_route_id={$id}"/>
      <action application="set" data="nexvary_outbound_destination={$prefix}{$dialTarget}"/>
      <action application="set" data="nexvary_outbound_target=sofia/gateway/{$gateway}/{$prefix}{$dialTarget}"/>
      <action application="lua" data="{$script}"/>
XML;
        }

        return <<<XML
{$billing}  <extension name="nexvary-outbound-{$id}"{$continue}>
    <condition field="destination_number" expression="^{$pattern}$">
      <action application="set" data="effective_caller_id_number=\${caller_id_number}"/>
{$billingMarker}{$bridgePolicy}{$dialActions}
    </condition>
  </extension>
XML;
    }


    private function renderOutboundBillingGuards(string $routeId, string $routePattern, array $limits): string
    {
        if ($limits === []) {
            return '';
        }
        $document = new \DOMDocument('1.0', 'UTF-8');
        $xml = '';
        foreach (['blocked', 'within'] as $status) {
            $numbers = $limits[$status] ?? [];
            if ($numbers === []) {
                continue;
            }
            $extension = $document->createElement('extension');
            $extension->setAttribute('name', "nexvary-billing-{$routeId}-{$status}");
            $numbers = implode('|', array_map(fn (string $number) => preg_quote($number), $numbers));
            $conditions = [
                'destination_number' => '^'.$routePattern.'$',
                '${sip_auth_realm}' => '^'.preg_quote($limits['realm']).'$',
                '${sip_auth_username}' => '^(?:'.$numbers.')$',
            ];
            if ($status === 'within') {
                $minutes = implode('|', $limits['valid_minutes']);
                $conditions['${strftime_tz(UTC %Y%m%d%H%M)}'] = '^(?!(?:'.$minutes.')$).*$';
            }
            foreach ($conditions as $field => $expression) {
                $condition = $extension->appendChild($document->createElement('condition'));
                $condition->setAttribute('field', $field);
                $condition->setAttribute('expression', $expression);
                $condition->setAttribute('break', 'on-false');
            }
            foreach ([
                'respond' => $status === 'within' ? '503 Billing status unavailable' : '403 Billing limit reached',
                'hangup' => $status === 'within' ? 'NORMAL_TEMPORARY_FAILURE' : 'CALL_REJECTED',
            ] as $application => $data) {
                $action = $condition->appendChild($document->createElement('action'));
                $action->setAttribute('application', $application);
                $action->setAttribute('data', $data);
            }
            $xml .= $document->saveXML($extension)."\n";
        }

        return $xml;
    }

    // ── SIP Profiles ─────────────────────────────────────────────────────────

    public function withSipProfileLock(Closure $operation): mixed
    {
        $directory = "{$this->confDir}/sip_profiles/nexvary";
        abort_unless(is_dir($directory) && !is_link($directory), 503, 'The managed Sofia directory is unavailable.');

        // SIP listeners share the host's ports across all tenants.
        return $this->withConfigLock("{$directory}/.profiles.lock", $operation);
    }

    public function hasPendingSipProfileOperation(): bool
    {
        $path = $this->sipProfileOperationPath();

        return is_link($path) || File::exists($path);
    }

    public function readPendingSipProfileOperation(): ?array
    {
        return $this->readOperationJournal($this->sipProfileOperationPath(), 'SIP profile');
    }

    public function recordSipProfileOperation(array $operation): void
    {
        $this->recordOperationJournal($this->sipProfileOperationPath(), $operation);
    }

    public function clearSipProfileOperation(): void
    {
        $this->clearOperationJournal($this->sipProfileOperationPath(), 'SIP profile');
    }

    private function sipProfileOperationPath(): string
    {
        return "{$this->confDir}/sip_profiles/nexvary/.nexvary-profile-operation";
    }

    public function sipProfileName(SipProfile $profile): string
    {
        abort_unless(preg_match('/\A[0-9a-f-]{36}\z/D', $profile->id)
            && in_array($profile->type, ['internal', 'external'], true), 409, 'Invalid Sofia profile identity.');

        return "nexvary-{$profile->type}-{$profile->id}";
    }

    public function snapshotSipProfile(SipProfile $profile): ?string
    {
        $path = $this->sipProfilePath($profile);
        if (!file_exists($path)) {
            return null;
        }
        abort_unless(is_file($path), 409, 'Invalid managed Sofia configuration file.');
        $xml = File::get($path);
        $document = new DOMDocument();
        abort_unless($xml !== '' && $document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
            && $document->doctype === null && $document->documentElement?->tagName === 'include'
            && $document->getElementsByTagName('profile')->length === 1
            && $document->getElementsByTagName('profile')->item(0)->getAttribute('name') === $this->sipProfileName($profile),
            409, 'The managed Sofia file does not match the profile.');

        return $xml;
    }

    public function restoreSipProfile(SipProfile $profile, ?string $xml): void
    {
        $path = $this->sipProfilePath($profile);
        $this->applyLocalConfigFile($path, $xml);
    }

    public function snapshotSipProfileMediaPolicy(SipProfile $profile, string $domain): ?string
    {
        $path = $this->sipProfileMediaPolicyPath($profile, $domain);
        if (!file_exists($path)) {
            return null;
        }

        abort_unless(is_file($path), 409, 'Invalid managed Sofia media policy file.');
        $xml = File::get($path);
        abort_unless($xml === $this->renderSipProfileMediaPolicy($profile), 409,
            'An operator-defined Sofia media policy requires review.');

        return $xml;
    }

    public function restoreSipProfileMediaPolicy(SipProfile $profile, string $domain, ?string $xml): void
    {
        $this->applyLocalConfigFile($this->sipProfileMediaPolicyPath($profile, $domain), $xml);
    }

    public function renderSipProfileMediaPolicy(SipProfile $profile): string
    {
        return sprintf(<<<'XML'
<include>
  <extension name="secure-media-%1$s" continue="true">
    <condition field="${sofia_profile_name}" expression="^%1$s$"/>
    <condition field="${srtp_remote_audio_crypto_type}" expression="^.+$">
      <action application="export" data="rtp_secure_media=mandatory"/>
      <anti-action application="respond" data="488 Not Acceptable Here"/>
      <anti-action application="hangup" data="INCOMPATIBLE_DESTINATION"/>
    </condition>
  </extension>
</include>
XML, $this->sipProfileName($profile));
    }

    private function sipProfileMediaPolicyPath(SipProfile $profile, string $domain): string
    {
        abort_unless(self::validExtensionIdentity('0', $domain), 409, 'Invalid SIP media policy domain.');
        $directory = "{$this->confDir}/dialplan/{$domain}";
        $path = $directory.'/00-secure-media-'.$this->sipProfileName($profile).'.xml';
        abort_if(is_link($directory) || is_link($path), 409, 'A managed SIP media policy path is a symbolic link.');

        return $path;
    }

    private function sipProfilePath(SipProfile $profile): string
    {
        $directory = "{$this->confDir}/sip_profiles/nexvary";
        $path = $directory.'/'.$this->sipProfileName($profile).'.xml';
        abort_if(is_link($directory) || is_link($path), 409, 'A managed Sofia path is a symbolic link.');

        return $path;
    }

    public function renderSipProfileXml(SipProfile $profile, string $domain): string
    {
        $bind = $profile->sip_ip ?? '$${local_ip_v4}';
        $rtp = $profile->rtp_ip ?? $bind;
        $codecPrefs = implode(',', $profile->codecs ?: SipProfile::defaultCodecs());
        $parameters = [
            'sip-port' => $profile->sip_port,
            'sip-ip' => $bind,
            'rtp-ip' => $rtp,
            'dialplan' => 'XML',
            'context' => $domain,
            'challenge-realm' => $domain,
            'force-register-domain' => $domain,
            'force-register-db-domain' => $domain,
            'force-subscription-domain' => $domain,
            'auth-calls' => 'true',
            'inbound-reg-force-matching-username' => 'true',
            'accept-blind-reg' => 'false',
            'accept-blind-auth' => 'false',
            'aggressive-nat-detection' => $profile->aggressive_nat_detection ? 'true' : 'false',
            'rtp-timeout-sec' => $profile->rtp_timeout,
            'rtp-hold-timeout-sec' => $profile->rtp_hold_timeout,
            'inbound-codec-prefs' => $codecPrefs,
            'outbound-codec-prefs' => $codecPrefs,
            'require-secure-rtp' => $profile->srtp_mode === 'mandatory' ? 'true' : 'false',
        ];
        if ($profile->nat_enabled) {
            $parameters['NDLB-force-rport'] = 'true';
        }
        if ($profile->ext_sip_ip !== null) {
            $parameters['ext-sip-ip'] = $profile->ext_sip_ip;
        }
        if ($profile->ext_rtp_ip !== null) {
            $parameters['ext-rtp-ip'] = $profile->ext_rtp_ip;
        }
        if ($profile->tls_enabled) {
            $parameters += [
                'tls' => 'true',
                'tls-only' => $profile->srtp_mode === 'mandatory' ? 'true' : 'false',
                'tls-sip-port' => $profile->tls_port ?? ($profile->sip_port + 1),
                'tls-cert-dir' => '$${certs_dir}',
                'tls-version' => 'tlsv1.2,tlsv1.3',
            ];
        }
        if ($profile->srtp_mode === 'mandatory') {
            $parameters['inbound-late-negotiation'] = 'false';
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;
        $include = $document->appendChild($document->createElement('include'));
        $element = $include->appendChild($document->createElement('profile'));
        $element->setAttribute('name', $this->sipProfileName($profile));
        $settings = $element->appendChild($document->createElement('settings'));
        foreach ($parameters as $key => $value) {
            $param = $settings->appendChild($document->createElement('param'));
            $param->setAttribute('name', $key);
            $param->setAttribute('value', (string) $value);
        }
        $xml = $document->saveXML();
        $verified = new DOMDocument();
        abort_unless($xml !== false && $verified->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING),
            422, 'The generated Sofia configuration is invalid.');

        return $xml;
    }

    private function renderIvrMenuXml(string $menuId, array $menu): string
    {
        $greeting = htmlspecialchars($menu['greeting_file'], ENT_XML1 | ENT_QUOTES);
        $arabic = ($menu['prompt_locale'] ?? 'en') === 'ar';
        $sounds = $arabic ? '$${sounds_dir}/ar/sa/nexvary' : '$${sounds_dir}/en/us/callie';
        $invalid = isset($menu['invalid_file'])
            ? $sounds.'/'.htmlspecialchars($menu['invalid_file'], ENT_XML1 | ENT_QUOTES)
            : ($arabic ? 'silence_stream://250' : $sounds.'/ivr/ivr-that_was_an_invalid_entry.wav');
        $exit = isset($menu['exit_file'])
            ? $sounds.'/'.htmlspecialchars($menu['exit_file'], ENT_XML1 | ENT_QUOTES)
            : ($arabic ? 'silence_stream://250' : $sounds.'/voicemail/vm-goodbye.wav');
        $timeout = $menu['timeout'];
        $maxRetries = $menu['max_retries'];

        $entries = '';
        foreach ($menu['entries'] ?? [] as $entry) {
            $digit = htmlspecialchars($entry['digit'], ENT_XML1 | ENT_QUOTES);
            $action = htmlspecialchars($entry['action'], ENT_XML1 | ENT_QUOTES);
            $param = htmlspecialchars($entry['param'], ENT_XML1 | ENT_QUOTES);
            $entries .= "    <entry action=\"{$action}\" digits=\"{$digit}\" param=\"{$param}\"/>\n";
        }

        return <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="no"?>
<include>
  <menu name="nexvary-ivr-{$menuId}"
        greet-long="{$sounds}/{$greeting}"
        greet-short="{$sounds}/{$greeting}"
        invalid-sound="{$invalid}"
        exit-sound="{$exit}"
        digit-len="{$menu['digit_length']}"
        timeout="{$timeout}"
        max-failures="{$maxRetries}"
        max-timeouts="{$maxRetries}">
{$entries}
  </menu>
</include>
XML;
    }


    private function renderIvrDialplanXml(string $menuId, string $domain): string
    {
        $domainMatch = preg_quote($domain, '~');
        return <<<XML
<include>
  <extension name="nexvary-ivr-{$menuId}">
    <condition field="\${domain_name}" expression="^{$domainMatch}$" break="on-false"/>
    <condition field="destination_number" expression="^{$menuId}$">
      <action application="answer"/>
      <action application="ivr" data="nexvary-ivr-{$menuId}"/>
      <action application="hangup" data="NORMAL_CLEARING"/>
    </condition>
  </extension>
</include>
XML;
    }

    public function reconcileQueueDialplan(string $domain, string $queueId, ?string $xml, Closure $reload): void
    {
        abort_unless(preg_match(self::SIP_DOMAIN_PATTERN, $domain) && Str::isUuid($queueId), 422, 'Invalid queue identity.');
        $path = "{$this->confDir}/dialplan/{$domain}/nexvary-queue-dp-{$queueId}.xml";
        $this->reconcileLocalConfig($path, [$path => $xml], $reload, 'queue dialplan');
    }

    public function reconcileManagedQueue(string $domain, string $queueId, ?string $dialplan, array $definitions, Closure $reload): void
    {
        abort_unless(self::validExtensionIdentity('0', $domain) && Str::isUuid($queueId), 422, 'Invalid queue identity.');
        $catalog = "{$this->confDir}/autoload_configs/callcenter.conf.xml";
        $definitionsDirectory = dirname($catalog).'/nexvary-callcenter';
        abort_if(is_link(dirname($catalog)) || is_link($catalog) || is_link($definitionsDirectory), 409,
            'The call center configuration path is a symbolic link.');
        $route = "{$this->confDir}/dialplan/{$domain}/nexvary-queue-dp-{$queueId}.xml";
        $this->withConfigLock($definitionsDirectory.'/.nexvary.lock', function () use ($catalog, $definitionsDirectory, $route, $definitions, $queueId, $dialplan, $reload) {
            $files = [];
            if ($definitions !== []) {
                $contents = $this->managedQueueCatalog($catalog, $definitionsDirectory);
                if ($contents !== null) {
                    $files[$catalog] = $contents;
                }
            }
            $active = [];
            foreach (['queues', 'agents', 'tiers'] as $section) {
                $file = "{$definitionsDirectory}/{$section}/{$queueId}.xml";
                $files[$file] = $definitions[$section] ?? null;
                $active[$section] = $file;
            }
            $files[$route] = $dialplan;
            $files["{$definitionsDirectory}/{$queueId}.lua"] = str_contains((string) $dialplan, 'application="lua"')
                ? File::get(resource_path('pbx/queue-entry.lua')) : null;
            $this->reconcileLocalConfig($route, $files, static fn () => $reload($active), 'managed call queue');
        });
    }

    public function recordingNoticePath(string $domain): string
    {
        abort_unless(self::validExtensionIdentity('0', $domain) && str_contains($domain, '.'), 422, 'Invalid recording tenant identity.');

        return "{$this->confDir}/dialplan/{$domain}/nexvary-recording-notice.wav";
    }

    public function reconcileMailbox(Extension $box, string $domain, ?string $xml, Closure $reload): void
    {
        abort_unless(self::validExtensionIdentity($box->number, $domain) && \Illuminate\Support\Str::isUuid($box->id), 409);
        $this->assertTenantManifestsManaged($domain);
        if ($xml !== null) {
            $this->ensureManagedExtensionIdentity($box, $domain);
        }
        $path = "{$this->confDir}/dialplan/{$domain}/30-nexvary-mailbox-{$box->id}.xml";
        $guard = "{$this->confDir}/dialplan/{$domain}/mailbox-capacity-{$box->id}.lua";
        $files = [$path => $xml, $guard => str_contains((string) $xml, 'mailbox-capacity-') ? MailboxCapacity::guard($box, $domain) : null];
        $this->reconcileLocalConfig($path, $files, $reload, 'voicemail fallback', true);
    }

    public function reconcileRecordingConsent(string $domain, ?string $dialplan, ?string $notice, Closure $reload, ?string $guard = null): void
    {
        $noticePath = $this->recordingNoticePath($domain);
        $route = dirname($noticePath).'/20-nexvary-recording-consent.xml';
        $files = [$route => $dialplan, dirname($noticePath).'/nexvary-recording-reservation.lua' => $guard];
        if ($dialplan === null) {
            $files[$noticePath] = $notice;
        }
        $this->reconcileLocalConfig($route, $files, $reload, 'recording consent', true);
    }

    private function managedQueueCatalog(string $catalog, string $definitionsDirectory): ?string
    {
        abort_unless(is_file($catalog), 409, 'The call center configuration requires operator review.');
        $document = new DOMDocument();
        $document->preserveWhiteSpace = false;
        $document->formatOutput = true;
        abort_unless($document->loadXML(File::get($catalog), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
            && $document->doctype === null, 409, 'The call center configuration could not be read.');
        $xpath = new DOMXPath($document);
        $configuration = $xpath->query('/configuration[@name="callcenter.conf"]');
        abort_unless($configuration->length === 1, 409, 'The call center configuration requires operator review.');

        $changed = false;
        foreach (['queues', 'agents', 'tiers'] as $name) {
            $sections = $xpath->query($name, $configuration->item(0));
            abort_unless($sections->length === 1, 409, 'The call center configuration requires operator review.');
            $directory = "{$definitionsDirectory}/{$name}";
            abort_if(is_link($directory), 409, 'The call center configuration path is a symbolic link.');
            $this->ensureDir($directory);
            $includePath = "nexvary-callcenter/{$name}/*.xml";
            $includes = $xpath->query('X-PRE-PROCESS[@cmd="include" and @data="'.$includePath.'"]', $sections->item(0));
            abort_if($includes->length > 1, 409, 'The call center configuration contains duplicate managed includes.');
            if ($includes->length === 0) {
                $include = $sections->item(0)->appendChild($document->createElement('X-PRE-PROCESS'));
                $include->setAttribute('cmd', 'include');
                $include->setAttribute('data', $includePath);
                $changed = true;
            }
        }
        return $changed ? $document->saveXML() : null;
    }

    public function reconcileRingGroupDialplan(string $domain, string $groupId, ?string $xml, Closure $reload): void
    {
        abort_unless(preg_match(self::SIP_DOMAIN_PATTERN, $domain) && Str::isUuid($groupId), 422, 'Invalid ring group identity.');
        $path = "{$this->confDir}/dialplan/{$domain}/nexvary-rg-{$groupId}.xml";
        $this->reconcileLocalConfig($path, [$path => $xml], $reload, 'ring group dialplan');
    }

    public function reconcileDialplanRule(string $domain, string $ruleId, ?string $xml, Closure $reload): void
    {
        abort_unless(preg_match(self::SIP_DOMAIN_PATTERN, $domain) && Str::isUuid($ruleId), 422, 'Invalid dialplan rule identity.');
        $path = "{$this->confDir}/dialplan/{$domain}/nexvary-rule-{$ruleId}.xml";
        $this->reconcileLocalConfig($path, [$path => $xml], $reload, 'dialplan rule');
    }

    public function reconcileBusinessHoursDialplan(string $domain, string $scheduleId, ?string $xml, Closure $reload): void
    {
        PbxMode::requireLocalManagement();
        abort_unless(preg_match(self::SIP_DOMAIN_PATTERN, $domain) && Str::isUuid($scheduleId), 422, 'Invalid schedule identity.');
        $path = "{$this->confDir}/dialplan/{$domain}/nexvary-bh-{$scheduleId}.xml";
        $this->reconcileLocalConfig($path, [$path => $xml], $reload, 'business hours dialplan');
    }

    public function reconcileDayNightDialplan(string $domain, string $modeId, ?string $xml, Closure $reload): void
    {
        abort_unless(preg_match(self::SIP_DOMAIN_PATTERN, $domain) && Str::isUuid($modeId), 422, 'Invalid day/night destination.');
        $path = "{$this->confDir}/dialplan/{$domain}/nexvary-day-night-{$modeId}.xml";
        $this->reconcileLocalConfig($path, [$path => $xml], $reload, 'day/night dialplan', true);
    }

    public function reconcileBlacklistDialplan(string $domain, string $entryId, ?string $xml, Closure $reload): void
    {
        abort_unless(preg_match(self::SIP_DOMAIN_PATTERN, $domain) && Str::isUuid($entryId), 422, 'Invalid blacklist identity.');
        $directory = "{$this->confDir}/dialplan/{$domain}";
        $path = "{$directory}/00-nexvary-blacklist-{$entryId}.xml";
        $legacy = "{$directory}/nexvary-blacklist-{$entryId}.xml";
        $this->reconcileLocalConfig($path, [$path => $xml, $legacy => null], $reload, 'blacklist dialplan');
    }

    public function withFlowPublicationLock(string $domain, string $flow, Closure $operation): mixed
    {
        $file = $this->flowConfigPath($domain, $flow);
        abort_if(is_link(dirname($file)), 409, 'The dialplan directory is a symbolic link.');

        return $this->withConfigLock($file.'.publication', $operation);
    }

    public function reconcileFlow(string $domain, string $flow, ?string $xml, Closure $reload): void
    {
        $file = $this->flowConfigPath($domain, $flow);
        $this->reconcileLocalConfig($file, [$file => $xml], $reload, 'call workflow');
    }

    private function flowConfigPath(string $domain, string $flow): string
    {
        PbxMode::requireLocalManagement();
        abort_unless(preg_match(self::SIP_DOMAIN_PATTERN, $domain) && Str::isUuid($flow), 422, 'Invalid workflow identity.');

        return "{$this->confDir}/dialplan/{$domain}/nexvary-flow-{$flow}.xml";
    }

    public function reconcileConference(string $domain, bool $enabled, Closure $reload, Closure $verify): void
    {
        PbxMode::requireLocalManagement();
        abort_unless(preg_match(self::SIP_DOMAIN_PATTERN, $domain), 422, 'Invalid conference domain.');
        $path = "{$this->confDir}/dialplan/{$domain}/19-nexvary-internal-conference.xml";
        $xml = $enabled ? strtr(File::get(resource_path('pbx/conference.xml')), [
            '__REALM_PATTERN__' => preg_quote($domain),
            '__REALM__' => $domain,
        ]) : null;
        $this->reconcileLocalConfig($path, [$path => $xml], $reload, 'conference', verify: $verify);
    }

    private function reconcileLocalConfig(string $lockPath, array $files, Closure $reload, string $feature,
        bool $skipUnchanged = false, ?Closure $verify = null): void
    {
        abort_if(is_link(dirname($lockPath)), 409, 'The dialplan directory is a symbolic link.');

        $this->withConfigLock($lockPath.'.lock', function () use ($files, $reload, $feature, $skipUnchanged, $verify) {
            $previous = [];
            foreach ($files as $path => $xml) {
                abort_if(is_link(dirname($path)) || is_link($path), 409, 'The PBX configuration path is a symbolic link.');
                $previous[$path] = File::exists($path) ? File::get($path) : null;
            }

            if ($skipUnchanged && $previous === $files) {
                return;
            }

            $applied = [];
            try {
                foreach ($files as $path => $xml) {
                    $this->applyLocalConfigFile($path, $xml);
                    $applied[] = $path;
                }
                abort_unless($reload() && ($verify === null || $verify()), 503, "FreeSWITCH did not accept the {$feature} configuration.");
            } catch (\Throwable $failure) {
                foreach (array_reverse($applied) as $path) {
                    $this->applyLocalConfigFile($path, $previous[$path]);
                }
                if ($applied !== [] && !$reload()) {
                    Log::warning('FreeSWITCH did not acknowledge reloading restored PBX configuration.', ['feature' => $feature]);
                }

                throw $failure;
            }
        });
    }

    private function applyLocalConfigFile(string $path, ?string $xml): void
    {
        if ($xml !== null) {
            $this->replaceProtectedConfigFile($path, $xml);
        } elseif (File::exists($path) && !File::delete($path)) {
            throw new RuntimeException('Unable to remove local PBX configuration.');
        }
    }

    /**
     * Write a FIFO queue config file into autoload_configs/fifo.conf.d/
     */
    public function writeFifoConfig(string $filename, string $xml): void
    {
        $dir = "{$this->confDir}/autoload_configs/fifo.conf.d";
        $this->ensureDir($dir);
        try {
            File::put("{$dir}/{$filename}", $xml);
        } catch (\Throwable $e) {
            Log::warning("FusionPbxConfigService: cannot write fifo config {$filename}: {$e->getMessage()}");
        }
    }

    /**
     * Remove a FIFO queue config file.
     */
    public function removeFifoConfig(string $filename): void
    {
        $path = "{$this->confDir}/autoload_configs/fifo.conf.d/{$filename}";
        if (File::exists($path)) {
            File::delete($path);
        }
    }

    /**
     * Write an arbitrary dialplan file into the tenant domain context.
     */
    public function writeDialplanFile(string $domain, string $filename, string $xml): void
    {
        $dir = "{$this->confDir}/dialplan/{$domain}";
        $this->ensureDir($dir);
        try {
            File::put("{$dir}/{$filename}", $xml);
        } catch (\Throwable $e) {
            Log::warning("FusionPbxConfigService: dialplan write failed: {$e->getMessage()}");
            throw $e;
        }
    }

    /**
     * Remove an arbitrary dialplan file from the tenant domain context.
     */
    public function removeDialplanFile(string $domain, string $filename): void
    {
        $path = "{$this->confDir}/dialplan/{$domain}/{$filename}";
        if (File::exists($path)) {
            File::delete($path);
        }
    }

    private function ensureDir(string $dir): void
    {
        if (!File::isDirectory($dir)) {
            try {
                // 0770: group nexvary-pbx (GID 2000) shared between the app user (uid 1001)
                // and the FreeSWITCH container (root). Setgid on the parent directory
                // (set by docker-entrypoint.sh) propagates the group to new subdirs.
                File::makeDirectory($dir, 0770, true);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("FusionPbxConfigService: cannot create directory {$dir}: {$e->getMessage()}");
            }
        }
    }

    private function timestamp(): string
    {
        return now()->toDateTimeString();
    }
}
