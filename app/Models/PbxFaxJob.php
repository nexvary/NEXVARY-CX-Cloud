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

    public function confirmedAt(): ?string
    {
        if ($this->state !== 'delivered' || !$this->call_uuid || !$this->finished_at || $this->pages < 1) {
            return null;
        }
        $match = $this->attempts->first(fn ($attempt) => $attempt->tenant_id === $this->tenant_id
            && $attempt->job_id === $this->id && $attempt->call_uuid === $this->call_uuid
            && $attempt->state === 'delivered' && (int) $attempt->pages === $this->pages
            && $attempt->finished_at && ($attempt->result_code === null || (int) $attempt->result_code === 0));

        return $match ? $this->finished_at->toIso8601String() : null;
    }

    protected function casts(): array
    {
        return ['available_at' => 'datetime', 'pages' => 'integer', 'finished_at' => 'datetime'];
    }
}
