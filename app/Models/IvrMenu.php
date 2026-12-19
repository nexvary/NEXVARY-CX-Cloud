<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class IvrMenu extends Model
{
    use HasFactory, HasUuids, BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'name', 'description', 'greeting_tts', 'greeting_file',
        'prompt_locale', 'invalid_file', 'exit_file',
        'timeout', 'timeout_ms', 'max_failures', 'max_retries', 'enabled',
    ];

    protected function casts(): array
    {
        return [
            'enabled'    => 'boolean',
            'timeout'      => 'integer',
            'max_failures' => 'integer',
        ];
    }

    public function entries(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(IvrEntry::class);
    }
}
