<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TenantUserGroup extends Model
{
    use HasUuids;

    public const ROLES = ['admin', 'agent'];

    protected $fillable = ['tenant_id', 'name', 'role'];

    public function members(): HasMany
    {
        return $this->hasMany(User::class, 'group_id')->where('tenant_id', $this->tenant_id);
    }
}
