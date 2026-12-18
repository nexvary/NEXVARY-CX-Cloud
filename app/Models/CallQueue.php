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

    public const MANAGED = [
        self::MANAGED_STRATEGY => 'longest-idle-agent',
        'managed-ring-all' => 'ring-all',
        'managed-round-robin' => 'round-robin',
        'managed-least-talk' => 'agent-with-least-talk-time',
        'managed-fewest-calls' => 'agent-with-fewest-calls',
        'managed-sequential' => 'top-down',
        'managed-priority' => 'longest-idle-agent',
        'managed-random' => 'random',
    ];

    public function usesManagedAgents(): bool
    {
        return isset(self::MANAGED[$this->strategy]);
    }

    public function acceptsCallbackKey(Tenant $tenant): bool
    {
        return $this->tenant_id === $tenant->id && $this->usesManagedAgents() && $this->welcome_sound
            && ($tenant->settings['queue_callback_prompts'][$this->id] ?? null) === $this->welcome_sound;
    }

    protected $fillable = [
        'record_notice', 'sla_seconds', 'estimate_seconds', 'estimate_prompt', 'overflow_type', 'overflow_id',
        'no_agent_seconds', 'welcome_sound', 'announcement_sound', 'position_sound',
        'tenant_id', 'name', 'extension', 'strategy', 'moh_sound', 'timeout', 'max_waiters',
        'announce_holdtime', 'enabled', 'overflow_extension', 'minimum_agent_skill', 'wrap_up_seconds',
    ];

    protected function casts(): array
    {
        return [
            'enabled'        => 'boolean',
            'announce_holdtime'=> 'boolean',
            'timeout'          => 'integer',
            'max_waiters'      => 'integer',
            'minimum_agent_skill' => 'integer',
            'wrap_up_seconds' => 'integer',
        ];
    }

    public function agents(): BelongsToMany
    {
        return $this->belongsToMany(CallAgent::class, 'call_queue_memberships', 'call_queue_id', 'call_agent_id')
            ->withPivot('tenant_id', 'status', 'priority')
            ->withTimestamps();
    }
}
