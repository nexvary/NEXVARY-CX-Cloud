<?php

namespace App\Services\PBX;

use App\Models\PbxFaxInbox;
use App\Models\PbxFaxReceipt;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SimpleXMLElement;

class FaxInbox
{
    private const MAX_BYTES = 24 * 1024 * 1024;

    public function available(): bool
    {
        $root = $this->storageRoot();

        return $root !== null && is_writable($root);
    }

    public function create(Tenant $tenant, string $name, bool $t38Enabled = false): PbxFaxInbox
    {
        PbxMode::requireLocalManagement();
        abort_unless($this->available(), 503, __('fax.storage_unavailable'));

        return DB::transaction(function () use ($tenant, $name, $t38Enabled): PbxFaxInbox {
            abort_unless(Tenant::where('status', 'active')->lockForUpdate()->find($tenant->id) !== null, 403);
            $inbox = PbxFaxInbox::create(['tenant_id' => $tenant->id, 'name' => $name, 'enabled' => true, 't38_enabled' => $t38Enabled]);
            $path = $this->directory($tenant->id, $inbox->id);
            foreach ([dirname($path), $path] as $directory) {
                if (!is_dir($directory) && @mkdir($directory, 02770)) {
                    abort_unless(chmod($directory, 02770), 503, __('fax.storage_unavailable'));
                }
                abort_unless(realpath($directory) === $directory && is_dir($directory) && is_writable($directory),
                    503, __('fax.storage_unavailable'));
            }

            return $inbox;
        });
    }

    public function destination(PbxFaxInbox $inbox): string
    {
        $directory = $this->directory($inbox->tenant_id, $inbox->id);
        abort_unless($inbox->enabled && is_dir($directory) && realpath($directory) === $directory, 503, __('fax.storage_unavailable'));

        return $directory.'/${uuid}.tiff';
    }

    public function receive(Tenant $tenant, string $callUuid, int $finished, SimpleXMLElement $variables): void
    {
        $inboxId = (string) $variables->nexvary_fax_inbox;
        $result = (string) $variables->fax_success;
        if (!Str::isUuid($inboxId) || !in_array($result, ['0', '1'], true) || PbxMode::fusionPbx()) {
            return;
        }
        $inbox = PbxFaxInbox::forTenant($tenant->id)->find($inboxId);
        if ($inbox === null) {
            return;
        }
        $pages = filter_var((string) $variables->fax_document_transferred_pages, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0, 'max_range' => 999]]);
        $ok = $result === '1' && $pages !== false && $pages > 0;
        $now = now();
        DB::transaction(function () use ($tenant, $callUuid, $inbox, $ok, $pages, $now, $finished) {
            $locked = Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $inserted = DB::table('pbx_fax_receipts')->insertOrIgnore([
            'id' => Str::uuid()->toString(), 'tenant_id' => $tenant->id, 'inbox_id' => $inbox->id,
            'call_uuid' => strtolower($callUuid), 'received' => $ok, 'pages' => $pages === false ? 0 : $pages,
            'finished_at' => $now->copy()->setTimestamp($finished), 'created_at' => $now,
        ]);
            if ($inserted && $ok) {
                $path = $this->storageRoot().'/'.$tenant->id.'/'.$inbox->id.'/'.strtolower($callUuid).'.tiff';
                $bytes = realpath($path) === $path && is_file($path) ? (int) @filesize($path) : 0;
                FaxUsage::record($locked, strtolower($callUuid), null, $pages, $bytes, $inbox->id);
            }
        });
    }

    public function download(PbxFaxReceipt $receipt, User $actor): string
    {
        $tenant = Tenant::findOrFail($receipt->tenant_id);
        abort_unless(($actor->tenant_id === $tenant->id || $actor->nativeOwnerLogin() !== null)
            && FaxUsage::includes($tenant, $actor->id, $receipt->inbox_id)
            && FaxUsage::allows($tenant, $actor->id, 'download'), 403);
        abort_unless($receipt->received && Str::isUuid($receipt->call_uuid), 404);
        $path = $this->directory($receipt->tenant_id, $receipt->inbox_id).'/'.$receipt->call_uuid.'.tiff';
        clearstatcache(true, $path);
        abort_unless(realpath($path) === $path && is_file($path) && is_readable($path)
            && (@lstat($path)['nlink'] ?? 0) === 1
            && filesize($path) > 8 && filesize($path) <= self::MAX_BYTES, 404);
        $header = @file_get_contents($path, length: 4);
        abort_unless(in_array($header, ["II*\0", "MM\0*"], true), 404);

        DB::table('audit_logs')->insert([
            'tenant_id' => $receipt->tenant_id,
            'id' => Str::uuid()->toString(), 'user_id' => $actor->id, 'action' => 'fax.document.download_requested',
            'new_values' => json_encode(['tenant_id' => $receipt->tenant_id, 'receipt_id' => $receipt->id], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $path;
    }

    private function directory(string $tenant, string $inbox): string
    {
        $root = $this->storageRoot();
        abort_unless($root !== null, 503, __('fax.storage_unavailable'));
        abort_unless(Str::isUuid($tenant) && Str::isUuid($inbox), 404);

        return $root.'/'.$tenant.'/'.$inbox;
    }

    public function storageRoot(): ?string
    {
        $root = rtrim((string) config('nexvary.freeswitch.fax_dir'), '/');

        return preg_match('~\A(?:/[A-Za-z0-9_][A-Za-z0-9_.-]*)+\z~D', $root) && is_dir($root)
            && realpath($root) === $root ? $root : null;
    }
}
