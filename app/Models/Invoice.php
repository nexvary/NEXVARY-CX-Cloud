<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    use HasUuids;

    protected $fillable = [
        'invoice_number', 'billing_account_id', 'status', 'period_from', 'period_to',
        'minor_units', 'subtotal', 'tax', 'total', 'currency', 'line_items',
    ];

    public function getCasts(): array
    {
        $decimal = 'decimal:'.($this->attributes['minor_units'] ?? 2);

        return ['subtotal' => $decimal, 'tax' => $decimal, 'total' => $decimal] + parent::getCasts();
    }

    protected function casts(): array
    {
        return [
            'period_from' => 'date:Y-m-d',
            'period_to' => 'date:Y-m-d',
            'minor_units' => 'integer',
            'line_items' => 'array',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(BillingAccount::class, 'billing_account_id');
    }
}
