<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PbxFaxReceipt extends Model
{
    use BelongsToTenant, HasUuids;

    protected $hidden = ['tenant_id', 'call_uuid'];

    protected function casts(): array
    {
        return ['received' => 'boolean', 'pages' => 'integer', 'finished_at' => 'datetime'];
    }
}
