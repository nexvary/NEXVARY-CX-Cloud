<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class FaxAttempt extends Model
{
    protected $primaryKey = 'call_uuid';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;
    protected $appends = ['reason'];

    public function getReasonAttribute(): ?array
    {
        // Only translate known SpanDSP completion codes. Never echo switch text.
        if (!in_array($this->state, ['failed', 'uncertain'], true) || $this->result_code === null) {
            return null;
        }
        $key = 'fax.t30_'.(int) $this->result_code;
        if (!\Illuminate\Support\Facades\Lang::hasForLocale($key, 'en')) {
            return null;
        }

        return ['en' => __($key, [], 'en'), 'ar' => __($key, [], 'ar')];
    }

    protected $visible = ['state', 'pages', 'result_code', 'reason', 'started_at', 'finished_at'];
}
