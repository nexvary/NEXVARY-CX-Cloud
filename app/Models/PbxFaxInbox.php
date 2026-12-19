<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PbxFaxInbox extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'name', 'enabled', 't38_enabled'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 't38_enabled' => 'boolean'];
    }
}
