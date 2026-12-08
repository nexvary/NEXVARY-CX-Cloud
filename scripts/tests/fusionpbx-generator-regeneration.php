<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc !== 2) {
    exit(64);
}

$sourcePath = $argv[1];
$source = file_get_contents($sourcePath);
if (!is_string($source)) {
    fwrite(STDERR, "Pinned FusionPBX CDR generator could not be read.\\n");
    exit(1);
}
$start = strpos($source, "if (!function_exists('xml_cdr_conf_xml')) {");
$end = strpos($source, "if (!function_exists('save_sip_profile_xml')) {", $start ?: 0);
if ($start === false || $end === false) {
    fwrite(STDERR, "Pinned FusionPBX CDR generator was not found.\n");
    exit(1);
}

define('PROJECT_PATH', '/var/www/fusionpbx');
function generate_password(): string
{
    return 'fusionpbx-generator-fixture';
}

$_SESSION = [];
$settings = new class {
    public function get(string $section, string $key): string
    {
        return '/etc/freeswitch';
    }
};
eval(substr($source, $start, $end - $start));

$directory = '/etc/freeswitch/autoload_configs';
$target = $directory.'/xml_cdr.conf.xml';
$marker = '<X-PRE-PROCESS cmd="include" data="/etc/nexvary/fusionpbx-cdr.xml"/>';
$credential = 'nexvary-managed-cdr:fixture-only-secret';

if (fileowner($directory) !== posix_getpwnam('www-data')['uid']) {
    fwrite(STDERR, "Unexpected fixture directory owner.\n");
    exit(1);
}
if ((fileperms($directory) & 0777) !== 0775) {
    fwrite(STDERR, "Fixture directory must reproduce www-data mode 775.\n");
    exit(1);
}
xml_cdr_conf_xml();
$generated = file_get_contents($target);
if (!is_string($generated) || !str_contains($generated, $marker) || str_contains($generated, $credential)) {
    fwrite(STDERR, "FusionPBX regeneration did not preserve the protected include boundary.\n");
    exit(1);
}
if (fileowner($target) !== posix_geteuid()) {
    fwrite(STDERR, "FusionPBX did not retain its writer ownership.\n");
    exit(1);
}
echo "PASS: FusionPBX 5.6.8 regenerated the www-data-owned CDR file and retained only the protected CX include.\n";
