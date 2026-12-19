<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class RingGroup extends Model
{
    use HasUuids, HasFactory, SoftDeletes, BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'name', 'extension', 'strategy', 'timeout',
        'destination', 'destination_type', 'enabled', 'pickup_enabled',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'pickup_enabled' => 'boolean',
        'timeout' => 'integer',
    ];

    public function members(): HasMany
    {
        return $this->hasMany(RingGroupMember::class)->orderBy('priority')->orderBy('created_at')->orderBy('id');
    }
}
