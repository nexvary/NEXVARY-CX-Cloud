<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CallQueue extends Model
{
    use HasFactory, HasUuids, BelongsToTenant;

    public const MANAGED_STRATEGY = 'managed-longest-idle';

    public function usesManagedAgents(): bool
    {
        return $this->strategy === self::MANAGED_STRATEGY;
    }

    protected $fillable = [
        'tenant_id', 'name', 'extension', 'strategy', 'moh_sound', 'timeout', 'max_waiters',
        'announce_holdtime', 'enabled', 'overflow_extension', 'minimum_agent_skill',
    ];

    protected function casts(): array
    {
        return [
            'enabled'        => 'boolean',
            'announce_holdtime'=> 'boolean',
            'timeout'          => 'integer',
            'max_waiters'      => 'integer',
            'minimum_agent_skill' => 'integer',
        ];
    }

    public function agents(): BelongsToMany
    {
        return $this->belongsToMany(CallAgent::class, 'call_queue_memberships', 'call_queue_id', 'call_agent_id')
            ->withPivot('tenant_id', 'status', 'priority')
            ->withTimestamps();
    }
}
