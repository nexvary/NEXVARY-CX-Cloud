<?php

use App\Models\Extension;
use App\Models\Tenant;
use App\Services\PBX\ExtensionService;
use App\Services\PBX\FreeSwitchService;
use App\Services\PBX\FusionPbxConfigService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

uses(Tests\TestCase::class, DatabaseTruncation::class);

it('restores extension XML when PostgreSQL rejects the transaction at commit', function () {
    $tenant = Tenant::factory()->create();
    $extension = Extension::factory()->create(['tenant_id' => $tenant->id, 'enabled' => true]);
    $directory = sys_get_temp_dir() . '/nx-extension-commit-' . Str::uuid();
    $config = new FusionPbxConfigService($directory);
    $fs = Mockery::mock(FreeSwitchService::class);
    $fs->shouldReceive('reloadDialplan')->twice()->andReturn(true);
    $fs->shouldReceive('extensionDirectoryContains')->twice()->with($extension->number, $tenant->sipDomain())
        ->andReturn(false, true);
    $fs->shouldReceive('revokeRegistrations')->once()->with($extension->number, $tenant->sipDomain())->andReturn(true);

    $domain = $tenant->sipDomain();
    $config->writeExtensionConfig($extension, 'synthetic-password', $domain);
    $snapshot = $config->snapshotExtensionConfig($extension, $domain);

    DB::unprepared(<<<SQL
        CREATE FUNCTION reject_test_extension_disable() RETURNS trigger LANGUAGE plpgsql AS $$
        BEGIN
            RAISE EXCEPTION 'Synthetic extension commit failure';
        END;
        $$;
        CREATE CONSTRAINT TRIGGER reject_test_extension_disable
        AFTER UPDATE ON extensions DEFERRABLE INITIALLY DEFERRED
        FOR EACH ROW WHEN (NOT NEW.enabled)
        EXECUTE FUNCTION reject_test_extension_disable();
        SQL);

    try {
        $service = new ExtensionService($config, $fs);
        expect(fn () => $service->setEnabled($extension, false))
            ->toThrow(PDOException::class, 'Synthetic extension commit failure');

        expect($extension->fresh()->enabled)->toBeTrue();
        expect($config->snapshotExtensionConfig($extension, $domain))->toBe($snapshot);
        expect($config->hasPendingExtensionOperation())->toBeFalse();
    } finally {
        File::deleteDirectory($directory);
        DB::unprepared('DROP TRIGGER reject_test_extension_disable ON extensions; DROP FUNCTION reject_test_extension_disable();');
        $extension->delete();
        $tenant->forceDelete();
    }
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'PostgreSQL deferred constraints required.');
