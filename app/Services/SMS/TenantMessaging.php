<?php

namespace App\Services\SMS;

use App\Models\Tenant;
use App\Services\Telnyx\TelnyxService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TenantMessaging
{
    private const PREFIX = 'sms.telnyx.v1.';

    private function __construct(
        private readonly string $tenant,
        private readonly ?array $policy,
        private readonly string $month,
    ) {}

    public static function forTenant(string $tenant): self
    {
        $row = DB::table('organization_settings')->where('key', self::PREFIX.$tenant)->first(['value']);
        $policy = null;
        if ($row) {
            try {
                $value = json_decode(Crypt::decryptString((string) $row->value), true);
                $policy = ($value['tenant'] ?? null) === $tenant ? $value : [];
            } catch (DecryptException) {
                $policy = [];
            }
        }

        return new self($tenant, $policy, now('UTC')->format('Y-m'));
    }

    public static function store(string $tenant, array $input): void
    {
        $policy = validator($input, [
            'api_key' => ['required', 'string', 'max:512', 'regex:/\\A[!-~]+\\z/'],
            'profile' => ['required', 'uuid'],
            'webhook' => ['required', 'string', 'max:64'],
            'senders' => ['required', 'array', 'list', 'max:100'],
            'senders.*' => ['required', 'distinct:strict', 'string', 'regex:/\\A\\+[1-9][0-9]{7,14}\\z/'],
            'monthly_usd_micros' => ['required', 'integer', 'between:0,1000000000000'],
            'brand_routes' => ['sometimes', 'array', 'max:100'],
            'brand_routes.*' => ['array:approval,until,usd_micros'],
            'brand_routes.*.approval' => ['required', 'string', 'max:120'],
            'brand_routes.*.until' => ['required', 'date_format:Y-m-d'],
            'brand_routes.*.usd_micros' => ['required', 'integer', 'between:1,100000000'],
            'rates' => ['present', 'array', 'max:500'],
            'rates.*' => ['integer', 'between:1,100000000'],
        ])->validate();
        foreach (array_keys($policy['brand_routes'] ?? []) as $prefix) {
            if (!preg_match('/\A\+[2-9][0-9]{0,14}\z/', (string) $prefix)) {
                throw new \InvalidArgumentException('Invalid approved brand prefix.');
            }
        }
        foreach (array_keys($policy['rates']) as $prefix) {
            if (!preg_match('/\\A\\+[1-9][0-9]{0,14}\\z/', (string) $prefix)) {
                throw new \InvalidArgumentException('Invalid destination prefix.');
            }
        }
        if (strlen((string) base64_decode($policy['webhook'], true)) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new \InvalidArgumentException('Invalid verification key.');
        }
        DB::transaction(function () use ($tenant, $policy) {
            Tenant::query()->whereKey($tenant)->where('status', 'active')->lockForUpdate()->firstOrFail();
            if (DB::table('dids')->where('tenant_id', $tenant)->where('enabled', true)->where('sms_enabled', true)
                ->whereIn('number', $policy['senders'])->count() !== count($policy['senders'])) {
                throw new \InvalidArgumentException('Inactive or unavailable number.');
            }
            self::put(self::PREFIX.$tenant, Crypt::encryptString(json_encode(
                ['tenant' => $tenant] + $policy, JSON_THROW_ON_ERROR
            )), 'encrypted');
        });
    }

    private static function put(string $key, string $value, string $type): void
    {
        DB::table('organization_settings')->upsert([[
            'id' => Str::uuid(), 'key' => $key, 'group' => 'sms', 'type' => $type, 'value' => $value,
            'created_at' => now(), 'updated_at' => now(),
        ]], ['key'], ['value', 'updated_at']);
    }

    public function configured(): bool
    {
        return $this->policy === null ? TelnyxService::configured() : isset($this->policy['api_key']);
    }

    public function senders(): ?array
    {
        return $this->policy === null ? null : ($this->policy['senders'] ?? []);
    }

    public function provider(): TelnyxService
    {
        if (!$this->configured()) {
            throw new DecryptException('Unavailable messaging configuration.');
        }

        return $this->policy === null ? TelnyxService::make() : new TelnyxService($this->policy['api_key']);
    }

    public function profile(): mixed
    {
        return $this->policy === null ? config('nexvary.telnyx.messaging_profile_id') : ($this->policy['profile'] ?? null);
    }

    public function webhook(): string
    {
        return $this->policy === null ? (string) config('nexvary.telnyx.webhook_public_key') : ($this->policy['webhook'] ?? '');
    }

    public function scope(string $providerScope): string
    {
        return $this->policy === null ? $providerScope : hash('sha256', $providerScope.'|'.$this->tenant.'|'.$this->month
            .'|'.json_encode($this->policy, JSON_THROW_ON_ERROR));
    }

    private function ledger(): string
    {
        return 'sms.reserve.'.$this->tenant.'.'.$this->month;
    }

    public function hasBrand(): bool
    {
        return !empty($this->policy['brand_routes']);
    }

    public function brandRate(string $destination): ?int
    {
        $best = null;
        $length = 0;
        foreach ($this->policy['brand_routes'] ?? [] as $prefix => $route) {
            if (strlen($prefix) > $length && str_starts_with($destination, $prefix)) {
                $length = strlen($prefix);
                $best = $route;
            }
        }

        return $best && $best['until'] >= now('UTC')->toDateString() ? (int) $best['usd_micros'] : null;
    }

    public function quote(string $destination, int $parts, bool $brand = false): array
    {
        if ($this->policy === null) {
            return $brand ? ['permitted' => false, 'usd_micros' => null] : [];
        }
        $price = null;
        $length = 0;
        foreach ($this->policy['rates'] ?? [] as $prefix => $rate) {
            if (strlen($prefix) > $length && str_starts_with($destination, $prefix)) {
                $price = $parts * (int) $rate;
                $length = strlen($prefix);
            }
        }
        if ($brand) {
            $rate = $this->brandRate($destination);
            $price = $rate === null ? null : $rate * $parts;
        }
        $row = DB::table('organization_settings')->where('key', $this->ledger())->first(['value']);
        $spent = $row ? filter_var($row->value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) : 0;
        $limit = (int) ($this->policy['monthly_usd_micros'] ?? 0);

        return ['usd_micros' => $price, 'permitted' => $price !== null && $spent !== false && $spent <= $limit - $price];
    }

    // Called only for a newly inserted message, under the active tenant row lock.
    public function reserve(string $sender, string $destination, int $parts, ?int $confirmed, bool $brand): ?string
    {
        if (!$brand && $this->policy === null) {
            return null;
        }
        $quote = $this->quote($destination, $parts, $brand);
        if (!$quote['permitted'] || $confirmed !== $quote['usd_micros'] || !in_array($sender, $this->senders(), true)) {
            throw ValidationException::withMessages(['body' => 'sms.policy_blocked']);
        }
        $spent = (int) DB::table('organization_settings')->where('key', $this->ledger())->value('value');
        self::put($this->ledger(), (string) ($spent + $quote['usd_micros']), 'integer');

        return 'pending:'.base64_encode(hex2bin($this->scope($this->provider()->dispatchScope($this->profile()))));
    }
}
