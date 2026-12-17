<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class FaxAttempt extends Model
{
    protected $primaryKey = 'call_uuid';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;
    protected $visible = ['state', 'pages', 'result_code', 'started_at', 'finished_at'];
}
