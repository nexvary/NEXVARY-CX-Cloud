<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Extension extends Model
{
    use HasFactory, HasUuids, BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'number', 'description', 'sip_password', 'voicemail_pin',
        'call_timeout', 'forward_enabled', 'forward_destination', 'follow_me_destinations',
        'dnd_enabled', 'voicemail_enabled', 'call_waiting', 'enabled',
        'mac_address', 'device_type', 'user_id', 'direct_pickup_enabled',
    ];

    protected $hidden = ['sip_password', 'voicemail_pin', 'mailbox_secret', 'pbx_operation_id', 'daily_spending_limit', 'limit_currency', 'limit_account_id'];

    // Existing integer rows remain readable until rotation. A damaged encrypted
    // credential must fail closed, even when a legacy column is also populated.
    public function getVoicemailPinAttribute($legacy): ?int
    {
        $secret = $this->attributes['mailbox_secret'] ?? null;
        if ($secret !== null) {
            return (int) \Illuminate\Support\Facades\Crypt::decryptString($secret);
        }

        return $legacy === null ? null : (int) $legacy;
    }

    public function setVoicemailPinAttribute($value): void
    {
        if ($value !== null && !preg_match('/^[0-9]{1,9}$/D', (string) $value)) {
            throw new \InvalidArgumentException('Invalid mailbox credential');
        }
        $this->attributes['mailbox_secret'] = $value === null ? null : \Illuminate\Support\Facades\Crypt::encryptString((string) $value);
        $this->attributes['voicemail_pin'] = null;
    }

    protected function casts(): array
    {
        return [
            'vm_fallback' => 'boolean',
            'vm_schedule' => 'array',
            'dnd_enabled'      => 'boolean',
            'forward_enabled'  => 'boolean',
        'follow_me_destinations' => 'array',
            'voicemail_enabled'=> 'boolean',
            'call_waiting'     => 'boolean',
            'enabled'          => 'boolean',
            'call_timeout'     => 'integer',
            'direct_pickup_enabled' => 'boolean',
        ];
    }

    public function phoneScope(): string
    {
        $owner = $this->user_id ? 'user:'.$this->user_id : 'shared:'.$this->sip_password;

        return hash_hmac('sha256', 'inbox:'.$this->tenant_id.'|'.$this->id.'|'.$this->number.'|'.$owner, config('app.key'));
    }

    public function tenant(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function callRecords(): HasMany
    {
        return $this->hasMany(CallRecord::class);
    }
}
