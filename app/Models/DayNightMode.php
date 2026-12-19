<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DayNightMode extends Model
{
    use HasUuids, HasFactory, BelongsToTenant;

    protected $table = 'day_night_modes';

    protected $fillable = [
        'tenant_id', 'name', 'mode', 'day_destination', 'night_destination', 'enabled',
    ];

    protected $casts = [
        'enabled' => 'boolean',
    ];

    public function hasDestinations(): bool
    {
        return filled($this->day_destination) && filled($this->night_destination);
    }

    public function scopeRoutable($query)
    {
        return $query->where('enabled', true)->whereNotNull('day_destination')->whereNotNull('night_destination')
            ->where('day_destination', '!=', '')->where('night_destination', '!=', '');
    }
}
