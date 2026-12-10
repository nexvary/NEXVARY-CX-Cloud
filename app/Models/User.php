<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements HasLocalePreference
{
    use HasFactory, HasUuids, HasRoles, Notifiable;
    use HasApiTokens { createToken as private issueSanctumToken; }

    public const NATIVE_OWNER_LOGIN = 'nexvary.com';

    protected static function booted(): void
    {
        static::saving(function (self $user): void {
            if ($user->exists && $user->isDirty('uses_native_owner_login')) {
                throw new \LogicException('Native owner login is immutable.');
            }
            if ($user->uses_native_owner_login && (!$user->isOwnerMarker() || $user->tenant_id !== null)) {
                throw new \LogicException('Native owner login belongs to the unbound system owner.');
            }
        });
    }

    public function nativeOwnerLogin(): ?string
    {
        return $this->uses_native_owner_login && $this->isSystemOwner()
            ? self::NATIVE_OWNER_LOGIN : null;
    }

    protected $fillable = [
        'tenant_id', 'name', 'email', 'password', 'locale', 'timezone',
        'mfa_enabled', 'mfa_secret', 'mfa_recovery_codes', 'mfa_enrolled_at',
        'extension_id', 'active', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token', 'mfa_secret', 'mfa_recovery_codes', 'mfa_generation'];

    protected function casts(): array
    {
        return [
            'email_verified_at'  => 'datetime',
            'last_login_at'      => 'datetime',
            'mfa_enrolled_at'    => 'datetime',
            'password'           => 'hashed',
            'mfa_enabled'        => 'boolean',
            'active'             => 'boolean',
            'uses_native_owner_login' => 'boolean',
            'mfa_recovery_codes' => 'array',
            'mfa_generation'     => 'integer',
        ];
    }

    public function preferredLocale(): string
    {
        return in_array($this->locale, ['ar', 'en'], true) ? $this->locale : config('app.fallback_locale');
    }

    public function tenantAccessGeneration(): ?int
    {
        if (!$this->active || $this->deleted_at !== null) {
            return null;
        }
        if ($this->tenant_id === null) {
            return 0;
        }

        $tenant = Tenant::query()->find($this->tenant_id, ['status', 'access_generation']);

        return $tenant?->isActive() ? (int) $tenant->access_generation : null;
    }

    public function isPlatformAdministrator(): bool
    {
        return $this->tenant_id === null && $this->hasRole('superadmin');
    }

    public function isSystemOwner(): bool
    {
        return $this->isOwnerMarker() && $this->isPlatformAdministrator();
    }

    public function isOwnerMarker(): bool
    {
        return (int) $this->system_owner === 1;
    }

    public function canManagePlatformAdministrators(): bool
    {
        return $this->isPlatformAdministrator()
            && ($this->isSystemOwner() || $this->permissions->contains('name', 'manage-platform-administrators'));
    }

    public function tokenHasExplicitAbility(string $ability): bool
    {
        $token = $this->currentAccessToken();

        return $token instanceof PersonalAccessToken && in_array($ability, $token->abilities ?? [], true);
    }

    public function createToken(string $name, array $abilities = ['*'], ?DateTimeInterface $expiresAt = null): NewAccessToken
    {
        $generation = $this->tenantAccessGeneration();
        abort_if($generation === null, 403);

        return DB::transaction(function () use ($name, $abilities, $expiresAt, $generation) {
            $token = $this->issueSanctumToken($name, $abilities, $expiresAt);
            $token->accessToken->forceFill(['tenant_access_generation' => $generation])->saveOrFail();

            return $token;
        });
    }

    public function extension(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Extension::class);
    }

    public function callRecords(): HasMany
    {
        return $this->hasMany(CallRecord::class, 'agent_id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'assigned_to');
    }
}
