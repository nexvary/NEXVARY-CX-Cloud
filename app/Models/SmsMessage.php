<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SmsMessage extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'conversation_id', 'direction', 'body', 'status',
        'sender_id', 'telnyx_message_id', 'telnyx_event_id', 'sent_by',
        'error_message', 'cost', 'sent_at', 'delivered_at',
        'dispatch_id', 'dispatch_claim', 'dispatch_provider', 'dispatch_attempts', 'dispatch_due_at',
    ];

    protected $hidden = ['dispatch_id', 'dispatch_claim', 'dispatch_provider', 'dispatch_attempts', 'dispatch_due_at'];

    protected function casts(): array
    {
        return [
            'sent_at'      => 'datetime',
            'delivered_at' => 'datetime',
            'dispatch_attempts' => 'integer',
            'dispatch_due_at' => 'datetime',
        ];
    }

    public function conversation(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(SmsConversation::class, 'conversation_id');
    }
}
