<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PbxAnnouncement extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'name', 'duration_ms', 'sha256', 'enabled'];

    protected $casts = ['duration_ms' => 'integer', 'enabled' => 'boolean'];

    protected $hidden = ['sha256'];
}
