<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PbxFlow extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'name', 'draft', 'draft_version', 'updated_by'];

    protected function casts(): array
    {
        return ['draft' => 'array', 'draft_version' => 'integer', 'applied_version' => 'integer'];
    }

    public function publications(): HasMany
    {
        return $this->hasMany(PbxFlowPublication::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(PbxFlowRevision::class);
    }
}
