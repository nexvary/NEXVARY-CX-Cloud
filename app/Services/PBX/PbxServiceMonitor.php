<?php

namespace App\Services\PBX;

use App\Jobs\RecordQueueHeartbeat;
use Illuminate\Redis\RedisManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PDO;
use Throwable;

class PbxServiceMonitor
{
    private const STALE_AFTER = 180;

    public function __construct(private readonly FreeSwitchService $switch) {}

    public function sample(): void
    {
        Cache::store('file')->lock('nexvary:pbx-health-monitor', 30)->get(function () {
            $mode = $this->mode();
            $previous = $this->read();
            $sameMode = $mode === ($previous['mode'] ?? null);
            $services = $sameMode ? $previous['services'] : [];
            $history = $sameMode ? ($previous['history'] ?? []) : [];
            $results = [
                'freeswitch' => $this->check($this->switchReachable(...)),
                'postgresql' => $this->databaseHealthy(),
                'redis' => $this->redisHealthy(),
                'queue_worker' => $this->queueWorkerHealthy(),
                'web_application' => $this->webApplicationHealthy(),
            ];
            $time = now();
            $timestamp = $time->toIso8601String();
            foreach ($results as $name => $up) {
                if ($up === null) {
                    unset($services[$name]);
                    continue;
                }
                $alert = $services[$name]['alert'] ?? null;
                if (!$up && ($alert === null || $alert['recovered_at'] !== null)) {
                    $alert = ['id' => (string) Str::uuid(), 'opened_at' => $timestamp, 'recovered_at' => null];
                } elseif ($up && $alert !== null && $alert['recovered_at'] === null) {
                    $alert['recovered_at'] = $timestamp;
                }
                if ($alert !== null) {
                    $history[$alert['id']] = ['service' => $name] + $alert;
                }
                $services[$name] = ['up' => $up, 'alert' => $alert];
            }

            File::ensureDirectoryExists(dirname($this->path()), 0750);
            File::replace($this->path(), json_encode([
                'mode' => $mode,
                'sampled_at' => $time->timestamp,
                'checked_at' => $timestamp,
                'services' => $services,
                'history' => array_slice($history, -50, preserve_keys: true),
            ], JSON_THROW_ON_ERROR), 0640);
        });
    }

    public function latest(): array
    {
        $sample = $this->read();
        $mode = $this->mode();
        $matchingMode = $mode === ($sample['mode'] ?? null);
        $age = $matchingMode ? now()->timestamp - $sample['sampled_at'] : null;

        return [
            'mode' => $mode,
            'checked_at' => $matchingMode ? $sample['checked_at'] : null,
            'stale' => $age === null || $age < 0 || $age >= self::STALE_AFTER,
            'services' => $matchingMode ? $sample['services'] : (object) [],
            'history' => $matchingMode ? array_reverse(array_values($sample['history'] ?? [])) : [],
        ];
    }

    private function webApplicationHealthy(): ?bool
    {
        $url = config('nexvary.web_health_url');
        $parts = is_string($url) && filter_var($url, FILTER_VALIDATE_URL) ? parse_url($url) : [];
        if (!in_array($parts['scheme'] ?? null, ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }

        return $this->check(static function () use ($url) {
            $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(2)->timeout(2)->get($url);

            return $response->ok() && $response->json('status') === 'ok';
        });
    }

    private function queueWorkerHealthy(): ?bool
    {
        $path = RecordQueueHeartbeat::path();
        if (!File::isFile($path)) {
            return null;
        }

        try {
            $observed = File::get($path);
        } catch (Throwable) {
            return null;
        }

        if (!ctype_digit($observed) || (int) $observed > now()->timestamp) {
            return null;
        }

        return now()->timestamp - (int) $observed < self::STALE_AFTER;
    }

    public function databaseHealthy(): bool
    {
        return $this->check($this->databaseReachable(...));
    }

    public function redisHealthy(): bool
    {
        return $this->check($this->redisReachable(...));
    }

    protected function databaseReachable(): bool
    {
        $settings = DB::connection()->getConfig();
        unset($settings['name']);
        $settings['options'][PDO::ATTR_TIMEOUT] = 2;
        $connection = DB::build($settings);
        try {
            $connection->selectOne('SELECT 1');

            return true;
        } finally {
            DB::purge($connection->getName());
        }
    }

    protected function redisReachable(): bool
    {
        $settings = config('database.redis');
        $client = $settings['client'];
        $settings['default'] = array_replace($settings['default'], [
            'timeout' => 2.0,
            'read_timeout' => 2.0,
            'read_write_timeout' => 2.0,
            'max_retries' => 0,
        ]);
        $redis = (new RedisManager(app(), $client, $settings))->connection();
        try {
            $pong = $redis->ping();

            return $pong === true || in_array(strtoupper((string) $pong), ['PONG', '+PONG'], true);
        } finally {
            $redis->disconnect();
        }
    }

    private function check(callable $probe): bool
    {
        try {
            return $probe();
        } catch (Throwable) {
            return false;
        }
    }

    private function switchReachable(): bool
    {
        try {
            return $this->switch->probe();
        } finally {
            $this->switch->disconnect();
        }
    }

    private function mode(): string
    {
        return PbxMode::fusionPbx() ? 'managed' : 'standalone';
    }

    private function path(): string
    {
        return storage_path('app/private/pbx-service-health.json');
    }

    private function read(): array
    {
        try {
            $data = json_decode(File::get($this->path()), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return [];
        }

        return isset($data['mode'], $data['sampled_at'], $data['checked_at'], $data['services']) ? $data : [];
    }
}
