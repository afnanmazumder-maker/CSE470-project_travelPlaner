<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * R18: a reminder or alert for one traveler, shown in the in-app inbox and/or emailed.
 */
class Notification extends Model
{
    protected $table = 'trip_notifications';

    protected $fillable = [
        'type', 'title', 'message', 'url', 'budget_id', 'booking_id',
        'scheduled_at', 'dedupe_key', 'in_app',
    ];

    protected $hidden = ['dedupe_key'];

    protected $appends = ['is_read', 'type_label'];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime:Y-m-d\TH:i',
            'sent_at' => 'datetime',
            'read_at' => 'datetime',
            'in_app' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * Notifications that appear in the in-app inbox.
     *
     * @param  Builder<Notification>  $query
     */
    public function scopeInbox(Builder $query): void
    {
        $query->where('in_app', true);
    }

    /**
     * @param  Builder<Notification>  $query
     */
    public function scopeUnread(Builder $query): void
    {
        $query->whereNull('read_at');
    }

    public function getIsReadAttribute(): bool
    {
        return $this->read_at !== null;
    }

    public function getTypeLabelAttribute(): string
    {
        return config("reminders.types.{$this->type}", $this->type);
    }

    public function markAsRead(): void
    {
        if ($this->read_at === null) {
            $this->forceFill(['read_at' => now()])->save();
        }
    }
}
