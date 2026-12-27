<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Rate extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'rate_table_id', 'prefix', 'description', 'destination_name',
        'rate_per_minute', 'billing_increment', 'minimum_duration', 'enabled',
    ];

    // Keep the legacy API name while writing the same column as CSV imports.
    protected function destinationName(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(
            get: fn () => $this->attributes['description'] ?? null,
            set: fn ($value) => ['description' => $value],
        );
    }

    protected function casts(): array
    {
        return [
            'rate_per_minute'  => 'decimal:6',
            'billing_increment'=> 'integer',
            'minimum_duration' => 'integer',
            'enabled'        => 'boolean',
        ];
    }

    public function rateTable(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(RateTable::class);
    }
}
