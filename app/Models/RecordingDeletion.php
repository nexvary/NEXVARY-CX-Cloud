<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecordingDeletion extends Model
{
    protected $primaryKey = 'record_id';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'record_id', 'tenant_id', 'requested_by', 'reason', 'attempts',
        'requested_at', 'completed_at', 'last_failed_at',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'requested_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'last_failed_at' => 'immutable_datetime',
        ];
    }
}
