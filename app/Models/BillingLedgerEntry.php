<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class BillingLedgerEntry extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'amount' => 'decimal:6',
            'balance_after' => 'decimal:6',
            'created_at' => 'datetime',
        ];
    }
}
