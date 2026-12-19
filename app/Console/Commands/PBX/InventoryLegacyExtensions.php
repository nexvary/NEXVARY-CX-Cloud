<?php

namespace App\Console\Commands\PBX;

use App\Models\Extension;
use App\Services\PBX\FusionPbxConfigService;
use DOMDocument;
use DOMXPath;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class InventoryLegacyExtensions extends Command
{
    protected $signature = 'nexvary:pbx:inventory-legacy-extensions {directory : Directory on an isolated copy of the FreeSWITCH configuration}';

    protected $description = 'Report suspected shared extension files and their verified owners without modifying the copy';

    public function handle(FusionPbxConfigService $config): int
    {
        $copy = realpath($this->argument('directory'));
        $live = realpath(config('nexvary.freeswitch.conf_dir'));
        if ($copy === false || !is_dir($copy) || ($live !== false && ($copy === $live || str_starts_with($copy, $live . '/')))) {
            $this->error('Supply the directory on a separate configuration copy.');

            return self::FAILURE;
        }

        $entries = [];
        foreach (['', 'default/'] as $relative) {
            $directory = $copy . '/' . rtrim($relative, '/');
            if (!is_dir($directory) || is_link($directory)) {
                continue;
            }
            foreach (File::files($directory) as $file) {
                if ($file->getExtension() !== 'xml') {
                    continue;
                }
                $path = $relative . $file->getFilename();
                if ($file->isLink() || !$file->isReadable() || $file->getSize() > 262144) {
                    $entries[] = ['path' => $path, 'status' => 'needs_review'];
                    continue;
                }

                $xml = File::get($file->getPathname());
                $document = new DOMDocument();
                if ($xml === '' || !$document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
                    || $document->doctype !== null) {
                    $entries[] = ['path' => $path, 'status' => 'needs_review'];
                    continue;
                }

                $xpath = new DOMXPath($document);
                if ($xpath->query('/include/domain')->length > 0 && $xpath->query('/include/user')->length === 0) {
                    continue;
                }
                $number = $xpath->evaluate('string(/include/user/@id)');
                $realm = $xpath->evaluate('string(/include/user/variables/variable[@name="domain_name"]/@value)');
                $matches = collect();
                if (FusionPbxConfigService::validExtensionIdentity($number, $realm)
                    && $file->getBasename('.xml') === $number) {
                    $matches = Extension::withoutGlobalScopes()->with('tenant')->where('number', $number)->get()
                        ->filter(fn (Extension $extension) => $extension->tenant?->sipDomain() === $realm
                            && $config->ownsExtensionConfig($extension, $realm, $xml));
                }

                $entries[] = ['path' => $path, 'status' => $matches->count() === 1 ? 'matched' : 'needs_review']
                    + ($matches->count() === 1 ? ['extension_id' => $matches->first()->id] : []);
            }
        }
        usort($entries, fn (array $a, array $b) => strcmp($a['path'], $b['path']));
        $this->line(json_encode($entries, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
