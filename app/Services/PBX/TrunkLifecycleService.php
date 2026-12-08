<?php

namespace App\Services\PBX;

use App\Models\Trunk;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class TrunkLifecycleService
{
    public function __construct(
        private readonly FusionPbxConfigService $config,
        private readonly FreeSwitchService $pbx,
        private readonly ManagedFusionPbxGateway $managed,
    ) {}

    public function update(Trunk $trunk, array $settings, ?string $password = null, bool $allowOfflineDisable = false, bool $forceApply = false): bool
    {
        if (PbxMode::fusionPbx()) {
            $this->changeManaged($trunk, function (Trunk $current) use ($settings, $password): void {
                $current->fill($settings);
                if ($password !== null && $password !== '') {
                    $current->sip_secret = $password;
                }
                if ($current->enabled && $current->auth_mode === 'credential' && $current->register && !$current->sip_secret) {
                    throw ValidationException::withMessages(['sip_password' => ['A SIP password is required to activate this gateway.']]);
                }
                $current->saveOrFail();
                $this->managed->publish($current);
            });

            return true;
        }

        return $this->config->withTrunkLock($trunk, function () use ($trunk, $settings, $password, $allowOfflineDisable, $forceApply) {
            $snapshot = null;
            $wasActive = false;
            $fileChanged = false;
            $startAttempted = false;
            $gateway = "nexvary-{$trunk->id}";

            try {
                return DB::transaction(function () use (
                    $trunk, $settings, $password, $gateway, $allowOfflineDisable, $forceApply,
                    &$snapshot, &$wasActive, &$fileChanged, &$startAttempted,
                ) {
                    $current = Trunk::query()->lockForUpdate()->findOrFail($trunk->id);
                    $wasActive = $current->enabled;
                    $current->fill($settings);
                    $replacement = $password !== null && $password !== '';
                    $requiresApply = $forceApply || $allowOfflineDisable || $replacement
                        || $current->isDirty(array_diff(array_keys($settings), ['name']));

                    $acknowledged = true;
                    if ($requiresApply) {
                        $snapshot = $this->config->snapshotTrunkConfig($current);
                        // Inspect existing XML even for a replacement before touching the file.
                        $previousPassword = $this->config->trunkPassword($current, $snapshot);
                        $credential = $replacement ? $password : $previousPassword;
                        if ($current->enabled && $current->auth_mode === 'credential' && $current->register && $credential === '') {
                            throw ValidationException::withMessages(['sip_password' => ['A SIP password is required to activate this gateway.']]);
                        }
                        if ($credential !== '' && $credential !== $current->sip_secret) {
                            $current->sip_secret = $credential;
                        }

                        if ($current->enabled) {
                            $this->config->writeTrunkConfig($current, $credential);
                            $fileChanged = true;
                            $startAttempted = true;
                            abort_unless($this->pbx->reloadGateway($gateway), 503, 'FreeSWITCH did not apply the SIP gateway configuration.');
                        } else {
                            if ($snapshot !== null) {
                                $this->config->deleteTrunkConfig($current);
                                $fileChanged = true;
                            }
                            if ($wasActive || $allowOfflineDisable) {
                                $acknowledged = $this->stopGateway($gateway);
                                abort_unless($acknowledged || $allowOfflineDisable, 503, 'FreeSWITCH did not disable the SIP gateway.');
                            }
                        }
                    }
                    if (!$current->save()) {
                        throw new RuntimeException('Could not save the SIP gateway.');
                    }

                    return $acknowledged;
                });
            } catch (Throwable $failure) {
                if ($fileChanged || $startAttempted) {
                    try {
                        if ($fileChanged) {
                            $this->config->restoreTrunkConfig($trunk, $snapshot);
                        }
                        $restored = $wasActive
                            ? $this->pbx->reloadGateway($gateway)
                            : (!$startAttempted || $this->stopGateway($gateway));
                        if (!$restored) {
                            Log::critical('SIP gateway rollback could not be acknowledged.', ['trunk_id' => $trunk->id]);
                        }
                    } catch (Throwable) {
                        Log::critical('SIP gateway rollback could not restore its configuration.', ['trunk_id' => $trunk->id]);
                    }
                }
                throw $failure;
            }
        });
    }

    public function delete(Trunk $trunk): void
    {
        if (PbxMode::fusionPbx()) {
            $this->changeManaged($trunk, function (Trunk $current): void {
                if (!$current->delete()) {
                    throw new RuntimeException('Could not delete the SIP gateway.');
                }
                $this->managed->remove($current);
            });

            return;
        }

        $this->config->withTrunkLock($trunk, function () use ($trunk) {
            $snapshot = null;
            $removedFile = false;
            $wasActive = false;
            $gateway = "nexvary-{$trunk->id}";
            try {
                DB::transaction(function () use ($trunk, $gateway, &$snapshot, &$removedFile, &$wasActive) {
                    $current = Trunk::query()->lockForUpdate()->findOrFail($trunk->id);
                    $snapshot = $this->config->snapshotTrunkConfig($current);
                    $wasActive = $current->enabled;
                    if ($snapshot !== null) {
                        $this->config->trunkPassword($current, $snapshot);
                        $this->config->deleteTrunkConfig($current);
                        $removedFile = true;
                    }
                    if ($wasActive || $removedFile) {
                        abort_unless($this->stopGateway($gateway), 503, 'FreeSWITCH did not remove the SIP gateway.');
                    }
                    if (!$current->delete()) {
                        throw new RuntimeException('Could not delete the SIP gateway.');
                    }
                });
            } catch (Throwable $failure) {
                if ($removedFile) {
                    try {
                        $this->config->restoreTrunkConfig($trunk, $snapshot);
                        if ($wasActive && !$this->pbx->reloadGateway($gateway)) {
                            Log::critical('SIP gateway delete rollback could not be acknowledged.', ['trunk_id' => $trunk->id]);
                        }
                    } catch (Throwable) {
                        Log::critical('SIP gateway delete rollback could not restore its configuration.', ['trunk_id' => $trunk->id]);
                    }
                }
                throw $failure;
            }
        });
    }

    /** @return array{enabled: bool, acknowledged: bool, observed: string|false} */
    public function reconnect(Trunk $trunk): array
    {
        if (PbxMode::fusionPbx()) {
            return DB::transaction(function () use ($trunk): array {
                $current = Trunk::query()->lockForUpdate()->findOrFail($trunk->id);
                if (!$current->enabled) {
                    return ['enabled' => false, 'acknowledged' => false, 'observed' => false];
                }
                $this->managed->refresh($current);

                return ['enabled' => true, 'acknowledged' => true, 'observed' => $this->pbx->api('sofia status gateway '.$current->id)];
            });
        }

        return $this->config->withTrunkLock($trunk, function () use ($trunk) {
            $current = Trunk::query()->findOrFail($trunk->id);
            if (!$current->enabled) {
                return ['enabled' => false, 'acknowledged' => false, 'observed' => false];
            }

            $gateway = "nexvary-{$current->id}";
            $acknowledged = $this->pbx->reloadGateway($gateway);

            return [
                'enabled' => true,
                'acknowledged' => $acknowledged,
                'observed' => $this->pbx->api("sofia status gateway {$gateway}"),
            ];
        });
    }

    private function changeManaged(Trunk $trunk, \Closure $operation): void
    {
        $previous = null;
        $applied = false;
        try {
            DB::transaction(function () use ($trunk, $operation, &$previous, &$applied): void {
                $current = Trunk::query()->lockForUpdate()->findOrFail($trunk->id);
                $previous = clone $current;
                $operation($current);
                $applied = true;
            });
        } catch (Throwable $failure) {
            if ($applied && $previous) {
                try {
                    $this->managed->publish($previous);
                } catch (Throwable) {
                    Log::critical('Managed FusionPBX gateway rollback requires reconciliation.', ['trunk_id' => $trunk->id]);
                }
            }
            throw $failure;
        }
    }

    private function stopGateway(string $gateway): bool
    {
        $response = $this->pbx->api("sofia profile external killgw {$gateway}");

        return $response !== false
            && (str_starts_with(trim($response), '+OK') || trim($response) === '-ERR no such gateway.');
    }
}
