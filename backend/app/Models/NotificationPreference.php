<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * R18: how a traveler wants to be reminded: channels per type, the daily digest and lead times.
 */
class NotificationPreference extends Model
{
    /** @var list<string> */
    public const CHANNELS = ['in_app', 'email'];

    protected $fillable = [
        'email_enabled', 'in_app_enabled', 'daily_digest', 'digest_time',
        'checkin_lead_hours', 'deadline_lead_days', 'types',
    ];

    protected function casts(): array
    {
        return [
            'email_enabled' => 'boolean',
            'in_app_enabled' => 'boolean',
            'daily_digest' => 'boolean',
            'checkin_lead_hours' => 'integer',
            'deadline_lead_days' => 'integer',
            'types' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The traveler's settings, created with the defaults the first time they are needed.
     */
    public static function for(User $user): self
    {
        $preference = static::where('user_id', $user->id)->first();

        if ($preference === null) {
            $preference = new static(config('reminders.defaults'));
            $preference->user()->associate($user);
            $preference->save();
        }

        return $preference;
    }

    /**
     * Whether a notification of this type may use this channel (in_app or email).
     */
    public function allows(string $type, string $channel): bool
    {
        if ($channel === 'email' && (! $this->email_enabled || in_array($type, config('reminders.in_app_only'), true))) {
            return false;
        }

        if ($channel === 'in_app' && ! $this->in_app_enabled) {
            return false;
        }

        if ($type === 'daily_digest' && ! $this->daily_digest) {
            return false;
        }

        return (bool) ($this->types[$type][$channel] ?? true);
    }

    /**
     * Every type with its label and the on/off state of each channel, for the settings page.
     *
     * @return list<array{type: string, label: string, in_app: bool, email: bool, email_available: bool}>
     */
    public function typeSettings(): array
    {
        return collect(config('reminders.types'))->map(fn (string $label, string $type): array => [
            'type' => $type,
            'label' => $label,
            'in_app' => (bool) ($this->types[$type]['in_app'] ?? true),
            'email' => (bool) ($this->types[$type]['email'] ?? true),
            'email_available' => ! in_array($type, config('reminders.in_app_only'), true),
        ])->values()->all();
    }
}
