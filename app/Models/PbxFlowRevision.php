<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PbxFlowRevision extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['version', 'name', 'graph', 'author_id', 'created_at'];

    public function publications(): HasMany
    {
        return $this->hasMany(PbxFlowPublication::class, 'pbx_flow_id', 'pbx_flow_id');
    }

    protected function casts(): array
    {
        return ['version' => 'integer', 'graph' => 'array', 'created_at' => 'datetime'];
    }
}
