<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Ticket extends Model
{
    use BelongsToTenant, HasFactory, HasUuids, SoftDeletes;

    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    public const STATUS_TRANSITIONS = [
        'open' => ['in_progress', 'resolved'],
        'in_progress' => ['open', 'resolved'],
        'resolved' => ['open', 'in_progress', 'closed'],
        'closed' => ['open'],
    ];

    protected $fillable = [
        'tenant_id', 'subject', 'description', 'status', 'priority',
        'contact_id', 'assigned_to', 'created_by', 'resolved_at', 'closed_at',
    ];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public static function canManage(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'superadmin']);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->whereNotNull('tickets.tenant_id')
            ->when(! self::canManage($user), fn (Builder $query) => $query->where(
                fn (Builder $owner) => $owner->where('tickets.created_by', $user->id)
                    ->orWhere('tickets.assigned_to', $user->id)
            ));
    }

    public function availableStatuses(User $actor): array
    {
        $status = $this->status === 'pending' ? 'in_progress' : $this->status;
        $allowed = self::STATUS_TRANSITIONS[$status] ?? ['open'];

        if (! self::canManage($actor)) {
            $allowed = array_values(array_diff($allowed, ['closed']));
            if ($status === 'closed') {
                return [];
            }
        }

        return $allowed;
    }

    public function contact(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function assignee(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(TicketReply::class);
    }
}
