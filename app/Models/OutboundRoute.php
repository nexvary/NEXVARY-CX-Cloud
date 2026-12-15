<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OutboundRoute extends Model
{
    use HasFactory, HasUuids, BelongsToTenant;

    protected $table = 'outbound_routes';

    protected $fillable = [
        'tenant_id', 'name', 'dial_pattern', 'trunk_id', 'trunk_prefix',
        'priority', 'enabled', 'allowed_roles',
    ];

    protected function casts(): array
    {
        return [
            'enabled'       => 'boolean',
            'priority'      => 'integer',
            'allowed_roles' => 'array',
        ];
    }

    public function allowsLineRole(?Extension $line): bool
    {
        if (!$this->allowed_roles) {
            return true;
        }
        if (!$line || $line->tenant_id !== $this->tenant_id || !$line->enabled || $line->deleted_at !== null) {
            return false;
        }

        // Re-read the assignment's owner on each decision, including delayed dispatch.
        $owner = $line->user()->where('tenant_id', $this->tenant_id)
            ->where('active', true)->whereNull('deleted_at')->first();

        return $owner !== null && $owner->hasAnyRole($this->allowed_roles);
    }

    public function trunk(): BelongsTo
    {
        return $this->belongsTo(Trunk::class);
    }
}
