<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PbxFlowRevision extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['version', 'name', 'graph', 'author_id', 'created_at'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'graph' => 'array', 'created_at' => 'datetime'];
    }
}
