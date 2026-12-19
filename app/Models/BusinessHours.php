<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BusinessHours extends Model
{
    use HasUuids, HasFactory, BelongsToTenant;

    protected $table = 'business_hours';

    protected $fillable = [
        'tenant_id', 'name', 'schedule', 'holidays', 'timezone', 'enabled',
        'open_destination', 'closed_destination',
    ];

    protected $casts = [
        'schedule'  => 'array',
        'holidays'  => 'array',
        'enabled'   => 'boolean',
    ];

    public function hasDestinations(): bool
    {
        return $this->open_destination !== null && $this->closed_destination !== null;
    }

    public function scopeRoutable($query)
    {
        return $query->where('enabled', true)->whereNotNull('open_destination')->whereNotNull('closed_destination');
    }
}
