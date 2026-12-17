<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PbxFaxJob extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'extension_id', 'actor_id', 'destination', 'fax_source_id', 'fax_route_id', 'fax_trunk_id', 'pages', 'sha256', 'source_sha256', 'state', 'call_uuid', 'finished_at'];

    protected $hidden = ['tenant_id', 'actor_id', 'sha256', 'source_sha256', 'call_uuid', 'report_fingerprint'];

    public function attempts(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(FaxAttempt::class, 'job_id')->orderByDesc('started_at');
    }

    protected function casts(): array
    {
        return ['available_at' => 'datetime', 'pages' => 'integer', 'finished_at' => 'datetime'];
    }
}
