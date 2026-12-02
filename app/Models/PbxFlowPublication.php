<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PbxFlowPublication extends Model
{
    use HasUuids;

    protected $fillable = ['id', 'pbx_flow_id', 'previous_id', 'version', 'domain', 'kind', 'state', 'compiled_xml', 'actor_id'];

    protected $hidden = ['domain', 'compiled_xml'];

    protected function casts(): array
    {
        return ['version' => 'integer'];
    }
}
