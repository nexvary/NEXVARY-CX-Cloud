<?php

namespace App\Services\Install;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Throwable;

class NativeOwnerInstallation
{
    public function provision(string $password): bool
    {
        if (!config('nexvary.native_owner_setup') || config('nexvary.freeswitch.fusionpbx') ||
            !preg_match('/\A[0-9a-f]{64}\z/', $password)) {
            return false;
        }

        $marker = storage_path('installed');
        $lock = fopen(storage_path('installation.lock'), 'c');
        if ($lock === false) {
            return false;
        }

        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                return false;
            }

            DB::transaction(function () use ($password) {
                $existing = User::query()->lockForUpdate()->first();
                if ($existing) {
                    if (User::query()->count() !== 1 || $existing->nativeOwnerLogin() === null ||
                        !$existing->active || $existing->deleted_at !== null ||
                        !Hash::check($password, $existing->password)) {
                        throw new RuntimeException('The database already contains accounts.');
                    }

                    return;
                }
                if (Installation::finished()) {
                    throw new RuntimeException('The deployment already reports installation complete.');
                }

                $owner = new User([
                    'name' => 'System Owner',
                    'email' => null,
                    'password' => $password,
                ]);
                $owner->forceFill(['system_owner' => 1, 'uses_native_owner_login' => true])->saveOrFail();
                Role::findOrCreate('superadmin', 'web');
                $owner->assignRole('superadmin');
                Tenant::create(['name' => 'NEXVARY Organization', 'slug' => 'main-org']);
            });

            if (!is_file($marker)) {
                $pending = tempnam(storage_path(), 'native-installed-');
                if ($pending === false) {
                    throw new RuntimeException('Could not stage the native installation marker.');
                }
                try {
                    if (file_put_contents($pending, "native\n") === false || !rename($pending, $marker)) {
                        throw new RuntimeException('Could not publish the native installation marker.');
                    }
                } finally {
                    if (is_file($pending)) {
                        unlink($pending);
                    }
                }
            }

            return true;
        } catch (Throwable) {
            // Errors from this operation may contain SQL values or local secrets.
            return false;
        } finally {
            fclose($lock);
        }
    }
}
