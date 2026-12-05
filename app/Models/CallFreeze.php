<?php

namespace App\Models;

use App\Models\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CallFreeze extends Model
{
    use HasUuids;

    protected $fillable = [
        'scope', 'tenant_id', 'trunk_id', 'reason',
        'activated_by', 'deactivated_by',
        'activated_at', 'deactivated_at', 'active',
    ];

    protected function casts(): array
    {
        return [
            'activated_at'   => 'datetime',
            'deactivated_at' => 'datetime',
            'active'         => 'boolean',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function trunk(): BelongsTo
    {
        return $this->belongsTo(Trunk::class);
    }

    public function activatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function deactivatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deactivated_by');
    }

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    public function scopeForAdministration(Builder $query, ?string $tenantId): Builder
    {
        return $query->whereNotNull('tenant_id')
            ->when($tenantId !== null, fn (Builder $query) => $query->where('tenant_id', $tenantId));
    }

    public function scopeActionable(Builder $query): Builder
    {
        return $query->active()->where(function (Builder $query) {
            $query->where('scope', 'tenant')
                ->orWhere(function (Builder $query) {
                    $query->where('scope', 'gateway')->whereHas('trunk', fn (Builder $trunk) => $trunk
                        ->withoutGlobalScope(TenantScope::class)
                        ->whereColumn('trunks.tenant_id', 'call_freezes.tenant_id'));
                });
        });
    }
}
